<?php
/**
 * Hi 无损音乐（flac.music.hi.cn）第三方平台代理
 *
 * 上游接口，全部为 POST + application/x-www-form-urlencoded：
 *   act=search   platform, keyword, page, size                     → 搜索结果，每条带 time / sign
 *   act=getUrl   platform, songid, format, bitrate, time, sign     → 音频直链
 *   act=getLyric platform, songid, time, sign                      → LRC 歌词（data 为纯文本）
 *
 * ⚠ 四个实测要点：
 *   1. 必须用 POST。GET 一律返回 {"code":-1,"msg":"搜索关键词不能为空"}（与方法无关，GET 读不到 body）。
 *   2. getUrl / getLyric 必须带上 search 下发的 time + sign，否则返回
 *      {"code":-3,"msg":"请求已过期"}。sign 由上游签发，本服务只做透传，不自行计算。
 *   3. 上游响应带 Content-Encoding: gzip，需 CURLOPT_ENCODING='' 让 curl 自动解压。
 *   4. 上游不返回任何 CORS 头，浏览器无法直连，必须经本代理中转。
 *
 * 用法：
 *   ?act=search&keyword=芒种&platform=kuwo&page=1&size=20
 *   ?act=url&platform=kuwo&songid=70136644&format=flac&bitrate=2000&time=1796279977&sign=...
 *   ?act=lyric&platform=kuwo&songid=70136644&time=1796279977&sign=...
 */

const HI_API_BASE = 'https://flac.music.hi.cn/ajax.php';
const HI_API_HOST = 'https://flac.music.hi.cn';

/** 允许的平台 */
const HI_PLATFORMS = ['kuwo', 'wyy'];

/** 平台中文名 */
function hi_platform_name(string $p): string
{
    return $p === 'wyy' ? '网易云' : '酷我';
}

/**
 * 向上游发 POST 请求，返回解码后的 JSON 数组
 *
 * @throws RuntimeException 网络失败或返回非 JSON
 */
function hi_post(string $act, array $params): array
{
    $ch = curl_init(HI_API_BASE . '?act=' . rawurlencode($act));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_ENCODING       => '',   // 关键：上游带 gzip，让 curl 自动解压
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded;charset=UTF-8',
            'Origin: ' . HI_API_HOST,
            'Referer: ' . HI_API_HOST . '/',
            'X-Requested-With: XMLHttpRequest',
            'Accept: application/json, text/plain, */*',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
                        . '(KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36',
        ],
    ]);

    $body = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('请求上游失败：' . $err);
    }
    if ($code !== 200) {
        throw new RuntimeException('上游返回 HTTP ' . $code);
    }
    $json = json_decode($body, true);
    if (!is_array($json)) {
        throw new RuntimeException('上游返回非 JSON：' . mb_substr((string)$body, 0, 200));
    }
    return $json;
}

/** 上游错误码 → 可读提示 */
function hi_error_message(array $json, string $fallback): string
{
    $msg = trim((string)($json['msg'] ?? ''));
    if ($msg !== '') {
        return $msg;
    }
    return $fallback;
}

/** 音质档位标签 */
function hi_quality_label(string $format, int $bitrate): string
{
    $format = strtolower($format);
    if ($format === 'flac') {
        return 'FLAC';
    }
    if ($bitrate >= 320) {
        return 'Hi-Res';
    }
    return '标准';
}

/** 整理搜索结果 */
function hi_build_search(array $json): array
{
    if ((int)($json['code'] ?? -1) !== 0) {
        throw new RuntimeException(hi_error_message($json, '搜索失败'));
    }
    $data = $json['data'] ?? [];
    $list = [];
    foreach ((array)($data['list'] ?? []) as $it) {
        if (!is_array($it)) {
            continue;
        }
        $minfo = [];
        foreach ((array)($it['minfo'] ?? []) as $m) {
            if (!is_array($m)) {
                continue;
            }
            $format  = strtolower((string)($m['format'] ?? 'mp3'));
            $bitrate = (int)($m['bitrate'] ?? 0);
            $minfo[] = [
                'level'   => (string)($m['level'] ?? ''),
                'format'  => $format,
                'bitrate' => $bitrate,
                'size'    => (string)($m['size'] ?? ''),
                'label'   => hi_quality_label($format, $bitrate),
            ];
        }
        $list[] = [
            'id'        => (string)($it['id'] ?? ''),
            'name'      => (string)($it['name'] ?? ''),
            'artist'    => (string)($it['artist'] ?? ''),
            'albumName' => (string)($it['album_name'] ?? ''),
            'pic'       => (string)($it['pic_url'] ?? ''),
            'duration'  => (int)($it['duration'] ?? 0),
            'link'      => (string)($it['link'] ?? ''),
            'hasHQ'     => !empty($it['hasHQ']),
            'hasSQ'     => !empty($it['hasSQ']),
            'minfo'     => $minfo,
            'time'      => (string)($it['time'] ?? ''),
            'sign'      => (string)($it['sign'] ?? ''),
        ];
    }
    return [
        'total' => (int)($data['total'] ?? count($list)),
        'list'  => $list,
    ];
}

/** 统一输出 */
function hi_out(int $code, string $message, $data = null): void
{
    echo json_encode([
        'code'    => $code,
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ---- 入口 ----
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store');

$act      = strtolower(trim((string)($_GET['act'] ?? 'search')));
$platform = strtolower(trim((string)($_GET['platform'] ?? 'kuwo')));
if (!in_array($platform, HI_PLATFORMS, true)) {
    $platform = 'kuwo';
}

try {
    // ---- 搜索 ----
    if ($act === 'search') {
        $keyword = trim((string)($_GET['keyword'] ?? ''));
        if ($keyword === '') {
            throw new InvalidArgumentException('请输入搜索关键词');
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $size = min(50, max(1, (int)($_GET['size'] ?? 20)));

        $json = hi_post('search', [
            'platform' => $platform,
            'keyword'  => $keyword,
            'page'     => $page,
            'size'     => $size,
        ]);
        $data = hi_build_search($json);
        hi_out(0, 'ok', [
            'platform' => $platform,
            'platformName' => hi_platform_name($platform),
            'keyword'  => $keyword,
            'page'     => $page,
            'size'     => $size,
            'total'    => $data['total'],
            'list'     => $data['list'],
        ]);
    }

    // ---- 取直链 ----
    if ($act === 'url') {
        $songid  = trim((string)($_GET['songid'] ?? ''));
        $format  = strtolower(trim((string)($_GET['format'] ?? 'mp3')));
        $bitrate = (int)($_GET['bitrate'] ?? 320);
        $time    = trim((string)($_GET['time'] ?? ''));
        $sign    = trim((string)($_GET['sign'] ?? ''));

        if ($songid === '' || $time === '' || $sign === '') {
            throw new InvalidArgumentException('缺少 songid / time / sign（请先搜索再解析）');
        }
        $json = hi_post('getUrl', [
            'platform' => $platform,
            'songid'   => $songid,
            'format'   => $format,
            'bitrate'  => $bitrate,
            'time'     => $time,
            'sign'     => $sign,
        ]);
        if ((int)($json['code'] ?? -1) !== 0) {
            throw new RuntimeException(hi_error_message($json, '获取直链失败'));
        }
        $d = $json['data'] ?? [];
        hi_out(0, 'ok', [
            'url'      => (string)($d['url'] ?? ''),
            'format'   => (string)($d['format'] ?? $format),
            'bitrate'  => (int)($d['bitrate'] ?? $bitrate),
            'duration' => (int)($d['duration'] ?? 0),
            'songid'   => (string)($d['songid'] ?? $songid),
        ]);
    }

    // ---- 取歌词 ----
    if ($act === 'lyric') {
        $songid = trim((string)($_GET['songid'] ?? ''));
        $time   = trim((string)($_GET['time'] ?? ''));
        $sign   = trim((string)($_GET['sign'] ?? ''));

        if ($songid === '' || $time === '' || $sign === '') {
            throw new InvalidArgumentException('缺少 songid / time / sign（请先搜索再解析）');
        }
        $json = hi_post('getLyric', [
            'platform' => $platform,
            'songid'   => $songid,
            'time'     => $time,
            'sign'     => $sign,
        ]);
        if ((int)($json['code'] ?? -1) !== 0) {
            throw new RuntimeException(hi_error_message($json, '获取歌词失败'));
        }
        hi_out(0, 'ok', [
            'songid' => $songid,
            'lyric'  => (string)($json['data'] ?? ''),
        ]);
    }

    hi_out(400, '未知的 act：' . $act);
} catch (Throwable $e) {
    hi_out(-1, $e->getMessage(), null);
}
