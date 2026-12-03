<?php
/**
 * 网易云音乐 — 模拟外链 / 流式代理
 *
 * 用途：作为 <audio src> 的同源地址，服务端跟随 302 后转发音频流。
 *   ?id=2164374962                  等价写法
 *   ?id=2164374962/2164374962.mp3   模拟网易云的外链格式（前端使用这个）
 *   ?id=2164374962.mp3              等价写法
 *
 * 好处：
 *   1. 同源地址，绕开浏览器跨域与防盗链限制；
 *   2. 转发 Range 请求，播放器可拖动进度、可秒开；
 *   3. 对外只暴露 id，不暴露源站带签名的长 URL。
 *
 * ⚠ 关键点（踩过的坑）：
 *   outer/url 返回的 302，Location 指向 m701/m801.music.126.net。
 *   若让 curl 直接跟随跳转，火山 CDN（volc-dcdn）会返回
 *   403 "Not Allowed For mXXX.music.126.net"；
 *   但只要不跟随、拿到 Location 后单独请求，就是 200（openresty/NOS 源站）。
 *   → 因此这里固定 CURLOPT_FOLLOWLOCATION=false，只取 Location。
 */

$raw = isset($_GET['id']) ? trim((string)$_GET['id']) : '';
if ($raw === '') {
    http_response_code(400);
    exit('缺少参数 id');
}

/**
 * 解析 id。
 * 支持三种写法：
 *   2164374962
 *   2164374962/2164374962.mp3      （模拟网易云外链格式）
 *   2164374962.mp3
 */
function wy_parse_id(string $raw): string
{
    $id = $raw;
    // 去掉路径部分与 .mp3 后缀
    if (($pos = strpos($id, '/')) !== false) {
        $id = substr($id, 0, $pos);
    }
    $id = preg_replace('/\.mp3$/i', '', $id);
    $id = trim($id);
    if ($id === '' || !ctype_digit($id)) {
        throw new InvalidArgumentException('id 非法：' . $raw);
    }
    return $id;
}

const WY_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/158.0.0.0 Safari/537.36';

/**
 * 取 outer/url 的 Location（不跟随跳转）
 */
function wy_location(string $id): string
{
    $src = 'http://music.163.com/song/media/outer/url?id=' . $id . '.mp3';
    $ch  = curl_init($src);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,   // 关键：不能跟随，否则 403
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_NOBODY         => true,
        CURLOPT_HTTPHEADER     => ['User-Agent: ' . WY_UA],
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $loc  = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);

    if ($code === 302 && $loc !== '') {
        // ⚠ Location 有两种形态，必须按 host 区分：
        //    mXXX.music.126.net/...  → 有效 CDN 地址
        //    music.163.com/404      → 无外链直链时的占位（同样返回 302）
        $host = strtolower((string)parse_url($loc, PHP_URL_HOST));
        if ($host !== '' && strpos($host, 'music.126.net') !== false) {
            return $loc;
        }
        throw new RuntimeException('该歌曲暂无外链直链（网易云返回 404 占位）');
    }
    throw new RuntimeException('该歌曲暂无外链直链（outer/url 返回 ' . $code . '）');
}

/**
 * 流式输出音频，并把浏览器的 Range 请求转发给源站
 */
function wy_stream(string $loc, string $id): void
{
    $range = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));

    // ---- 第 1 段：探测元信息（类型 / 总长度）----
    // 用 GET + Range: bytes=0-0 而不是 HEAD：
    // 部分源站对 HEAD 不返回 Content-Length（拿到 0），而 206 的
    // Content-Range 里带完整总长，更可靠。
    $probeHdr = ['User-Agent: ' . WY_UA, 'Range: bytes=0-0'];
    $hch = curl_init($loc);
    curl_setopt_array($hch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HEADER         => true,
        CURLOPT_HTTPHEADER     => $probeHdr,
    ]);
    $raw = curl_exec($hch);
    $code  = (int)curl_getinfo($hch, CURLINFO_HTTP_CODE);
    $ctype = (string)curl_getinfo($hch, CURLINFO_CONTENT_TYPE);
    $hsize = (int)curl_getinfo($hch, CURLINFO_HEADER_SIZE);
    curl_close($hch);

    if ($code >= 400) {
        http_response_code(502);
        header('Content-Type: text/plain; charset=utf-8');
        exit('源站返回 ' . $code);
    }

    // 从响应头里解析 Content-Range / Content-Length
    $headText = is_string($raw) ? substr($raw, 0, $hsize) : '';
    $total    = 0;
    if (preg_match('/Content-Range:\s*bytes\s+\d+-\d+\/(\d+)/i', $headText, $m)) {
        $total = (int)$m[1];
    } elseif (preg_match('/Content-Length:\s*(\d+)/i', $headText, $m)) {
        $total = (int)$m[1];
    }

    // ---- 第 2 段：发响应头 ----
    // Range 请求时上游返回 206 与 Content-Range，完整长度从 Content-Range 的 "/" 后取
    $hasRange = false;
    $upRange  = '';
    if ($range !== '' && preg_match('#^bytes=(\d*)-(\d*)$#', $range, $m)) {
        $hasRange = true;
        if ($m[1] === '' && $m[2] !== '') {
            // 尾部区间：bytes=-N 表示最后 N 字节
            $n = (int)$m[2];
            if ($n <= 0) {
                $n = 0;
            }
            $start = $total > 0 ? max(0, $total - $n) : 0;
            $end   = $total > 0 ? $total - 1 : 0;
        } else {
            $start = (int)$m[1];
            $end   = $m[2] === '' ? ($total > 0 ? $total - 1 : 0) : (int)$m[2];
            if ($total > 0 && $end >= $total) {
                $end = $total - 1;
            }
        }
        $len = $end - $start + 1;

        // 转成上游能识别的 Range（起点已确定时用闭区间表达）
        $upRange = 'bytes=' . $start . '-' . $end;

        http_response_code(206);
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $total);
        header('Content-Length: ' . $len);
    } else {
        http_response_code(200);
        if ($total > 0) {
            header('Content-Length: ' . $total);
        }
    }
    header('Content-Type: ' . ($ctype !== '' ? $ctype : 'audio/mpeg'));
    header('Accept-Ranges: bytes');
    header('Cache-Control: no-store');
    header('Access-Control-Allow-Origin: *');
    header('Content-Disposition: inline; filename="' . $id . '.mp3"');

    // ---- 第 3 段：流式转发正文 ----
    $headers = ['User-Agent: ' . WY_UA];
    if ($hasRange) {
        $headers[] = 'Range: ' . $upRange;
    }

    $ch = curl_init($loc);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 300,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_WRITEFUNCTION  => function ($c, $data) {
            echo $data;
            return strlen($data);
        },
    ]);
    curl_exec($ch);
    curl_close($ch);
}


// ---- 入口：纯流式代理 ----
// 支持三种写法：
//   302.php?id=2164374962
//   302.php?id=2164374962/2164374962.mp3     （模拟网易云外链格式，前端使用）
//   302.php?id=2164374962.mp3
try {
    $id = wy_parse_id($raw);
    wy_stream(wy_location($id), $id);
} catch (Throwable $e) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '直链获取失败：' . $e->getMessage();
}
