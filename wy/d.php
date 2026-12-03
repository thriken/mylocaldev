<?php
/**
 * 网易云音乐 — 下载代理
 *
 * 直链来源： http://music.163.com/song/media/outer/url?id=<id>.mp3  的 302 跳转
 *
 * 修正记录（原实现的三个缺陷）：
 *   1. HTML/PHP 警告输出会混在二进制正文之前，导致 MP3 的 ID3 头不在 offset 0；
 *   2. explode('download', $url) 在当前 CDN 路径格式下取不到值（Undefined array key 1）；
 *   3. 网易云 404 页面被当作 mp3 保存下来 —— 现在先校验真实 URL 再输出正文。
 */

$id       = isset($_GET['id']) ? trim((string)$_GET['id']) : '';
$filename = isset($_GET['n']) ? trim((string)$_GET['n']) : '';

if ($id === '' || !ctype_digit($id)) {
    http_response_code(400);
    exit('缺少参数或 id 非法');
}
if ($filename === '') {
    $filename = $id . '.mp3';
}

/** 跟随 302 取最终地址 */
function wy_final_url(string $url): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_NOBODY         => true,
        CURLOPT_HTTPHEADER     => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/158.0.0.0 Safari/537.36',
            'Referer: http://music.163.com/',
        ],
    ]);
    curl_exec($ch);
    $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($final === '' || $code >= 400) {
        throw new RuntimeException('该歌曲暂无外链直链（接口返回 ' . $code . '）');
    }
    if (stripos($final, '/404') !== false || stripos($final, '404.html') !== false) {
        throw new RuntimeException('该歌曲暂无外链直链（跳转到了 404）');
    }
    return $final;
}

/** RFC 5987 编码文件名，兼容中文 */
function content_disposition(string $name): string
{
    $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name);
    return 'attachment; filename="' . str_replace('"', '', $ascii) . '"; '
         . "filename*=UTF-8''" . rawurlencode($name);
}

try {
    $url = wy_final_url('http://music.163.com/song/media/outer/url?id=' . $id . '.mp3');
} catch (Throwable $e) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('下载失败：' . $e->getMessage());
}

// 取响应头（拿到真实大小与类型），同时不下载正文
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 5,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_TIMEOUT        => 60,
    CURLOPT_NOBODY         => true,
    CURLOPT_HTTPHEADER     => [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/158.0.0.0 Safari/537.36',
        'Referer: http://music.163.com/',
    ],
]);
curl_exec($ch);
$ctype   = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$clen    = (int)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
$code    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($code >= 400) {
    http_response_code(502);
    header('Content-Type: text/plain; charset=utf-8');
    exit('下载失败：源站返回 ' . $code);
}

// 校验是不是真的音频（网易云 404 会返回 text/html）
if ($ctype !== '' && stripos($ctype, 'audio') === false && stripos($ctype, 'octet-stream') === false) {
    http_response_code(502);
    header('Content-Type: text/plain; charset=utf-8');
    exit('下载失败：源站返回的不是音频（' . $ctype . '）');
}

// ---- 输出二进制正文（前面不能有任何输出，否则文件头会错位）----
header('Content-Type: ' . ($ctype !== '' ? $ctype : 'application/octet-stream'));
header('Content-Disposition: ' . content_disposition($filename));
if ($clen > 0) {
    header('Content-Length: ' . $clen);
}
header('Cache-Control: no-store');

$out = curl_init($url);
curl_setopt_array($out, [
    CURLOPT_RETURNTRANSFER => false,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 5,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_TIMEOUT        => 300,
    CURLOPT_HTTPHEADER     => [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/158.0.0.0 Safari/537.36',
        'Referer: http://music.163.com/',
    ],
]);
curl_exec($out);
curl_close($out);
