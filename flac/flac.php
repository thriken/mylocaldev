<?php
/**
 * Hi 无损音乐（flac.music.hi.cn）第三方平台代理
 *
 * 上游接口，全部为 POST + application/x-www-form-urlencoded：
 *   act=search    platform, keyword, page, size [, type]         → 搜索结果，每条带 time / sign / media_id
 *   act=getUrl    platform, songid, format, bitrate, time, sign  → 音频直链
 *   act=getLyric  platform, songid, time, sign                   → LRC 歌词（data 为纯文本）
 *   act=getShare  platform, songid, time, sign, code             → 夸克网盘分享链接
 *
 * 平台映射（与上游前端 index-mm-uc-v4.js 一致）：
 *   A     → platform=myhkw&type=kw   （酷我资源，后续接口 platform=myhkw，songid 用 media_id）
 *   B     → platform=myhkw&type=wy   （网易云资源，后续接口 platform=myhkw，songid 用 media_id）
 *   K     → platform=kuwo            （酷我无损，后续接口 platform=kuwo，songid 用 id）
 *   夸克  → platform=quark           （搜索结果无 minfo，点下载走 act=getShare 拿 pan.quark.cn 分享链接）
 *   W     → platform=wyy             （上游隐藏通道，保留兼容）
 *
 * ⚠ 实测要点：
 *   1. 必须用 POST。GET 一律返回 {"code":-1,"msg":"搜索关键词不能为空"}。
 *   2. getUrl / getLyric 必须带上 search 下发的 time + sign，否则报「请求已过期」。
 *   3. A / B 的 songid 必须传 media_id（形如 myhkw:kw:155391604），传纯 id 会报「参数校验失败」。
 *   4. 上游响应带 Content-Encoding: gzip，需 CURLOPT_ENCODING='' 让 curl 自动解压。
 *   5. 上游不返回 CORS 头，浏览器不能直连，必须经本代理中转。
 *
 * 用法：
 *   ?act=search&keyword=芒种&platform=myhkw:kw&page=1&size=20
 *   ?act=url&platform=myhkw:kw&songid=myhkw:kw:155391604&format=mp3&bitrate=&time=...&sign=...
 *   ?act=lyric&platform=myhkw:wy&songid=myhkw:wy:1375935067&time=...&sign=...
 *   ?act=share&platform=quark&songid=111914&time=...&sign=...&code=
 */

const HI_API_BASE = 'https://flac.music.hi.cn/ajax.php';
const HI_API_HOST = 'https://flac.music.hi.cn';

/** 允许的平台（前端下拉值） */
const HI_PLATFORMS = ['myhkw:kw', 'myhkw:wy', 'kuwo', 'quark', 'wyy'];

/** 平台中文名 */
function hi_platform_name(string $p): string
{
    $map = [
        'myhkw:kw' => 'A · 酷我',
        'myhkw:wy' => 'B · 网易云',
        'kuwo'     => 'K · 酷我',
        'quark'    => '夸克',
        'wyy'      => 'W · 网易云',
    ];
    return $map[$p] ?? $p;
}

/** 前端平台值 → 上游 platform */
function hi_upstream_platform(string $p): string
{
    return strpos($p, 'myhkw:') === 0 ? 'myhkw' : $p;
}

/** 前端平台值 → 上游 type（仅 myhkw:* 需要） */
function hi_upstream_type(string $p): string
{
    return strpos($p, 'myhkw:') === 0 ? substr($p, strlen('myhkw:')) : '';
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
    return $msg !== '' ? $msg : $fallback;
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
    if ($bitrate > 0) {
        return '标准';
    }
    return 'MP3';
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
            $format  = strtolower((string)($m['format'] ?? ''));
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
            'media_id'  => (string)($it['media_id'] ?? ''),
            'name'      => (string)($it['name'] ?? ''),
            'artist'    => (string)($it['artist'] ?? ''),
            'albumName' => (string)($it['album_name'] ?? ''),
            'pic'       => (string)($it['pic_url'] ?? ''),
            'duration'  => (int)($it['duration'] ?? 0),
            'link'      => (string)($it['link'] ?? ''),
            'upPlatform'=> (string)($it['platform'] ?? ''),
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
$platform = trim((string)($_GET['platform'] ?? 'myhkw:kw'));
if (!in_array($platform, HI_PLATFORMS, true)) {
    $platform = 'myhkw:kw';
}
$upPlatform = hi_upstream_platform($platform);

try {
    // ---- 搜索 ----
    if ($act === 'search') {
        $keyword = trim((string)($_GET['keyword'] ?? ''));
        if ($keyword === '') {
            throw new InvalidArgumentException('请输入搜索关键词');
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $size = min(50, max(1, (int)($_GET['size'] ?? 20)));

        $params = [
            'platform' => $upPlatform,
            'keyword'  => $keyword,
            'page'     => $page,
            'size'     => $size,
        ];
        $type = hi_upstream_type($platform);
        if ($type !== '') {
            $params['type'] = $type;
        }

        $json = hi_build_search(hi_post('search', $params));
        hi_out(0, 'ok', [
            'platform'     => $platform,
            'platformName' => hi_platform_name($platform),
            'keyword'      => $keyword,
            'page'         => $page,
            'size'         => $size,
            'total'        => $json['total'],
            'list'         => $json['list'],
        ]);
    }

    // ---- 取直链（A/B 的 songid 须传 media_id） ----
    if ($act === 'url') {
        $songid  = trim((string)($_GET['songid'] ?? ''));
        $format  = strtolower(trim((string)($_GET['format'] ?? 'mp3')));
        $bitrate = (int)($_GET['bitrate'] ?? 0);
        $time    = trim((string)($_GET['time'] ?? ''));
        $sign    = trim((string)($_GET['sign'] ?? ''));

        if ($songid === '' || $time === '' || $sign === '') {
            throw new InvalidArgumentException('缺少 songid / time / sign（请先搜索再解析）');
        }
        $json = hi_post('getUrl', [
            'platform' => $upPlatform,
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

    // ---- 取歌词（A/B 的 songid 须传 media_id） ----
    if ($act === 'lyric') {
        $songid = trim((string)($_GET['songid'] ?? ''));
        $time   = trim((string)($_GET['time'] ?? ''));
        $sign   = trim((string)($_GET['sign'] ?? ''));

        if ($songid === '' || $time === '' || $sign === '') {
            throw new InvalidArgumentException('缺少 songid / time / sign（请先搜索再解析）');
        }
        $json = hi_post('getLyric', [
            'platform' => $upPlatform,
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

    // ---- 夸克网盘分享链接 ----
    if ($act === 'share') {
        $songid = trim((string)($_GET['songid'] ?? ''));
        $time   = trim((string)($_GET['time'] ?? ''));
        $sign   = trim((string)($_GET['sign'] ?? ''));
        $code   = trim((string)($_GET['code'] ?? ''));

        if ($songid === '' || $time === '' || $sign === '') {
            throw new InvalidArgumentException('缺少 songid / time / sign（请先搜索再解析）');
        }
        $json = hi_post('getShare', [
            'platform' => 'quark',
            'songid'   => $songid,
            'time'     => $time,
            'sign'     => $sign,
            'code'     => $code,
        ]);
        if ((int)($json['code'] ?? -1) !== 0) {
            throw new RuntimeException(hi_error_message($json, '获取夸克分享失败'));
        }
        $d = $json['data'] ?? [];
        hi_out(0, 'ok', [
            'url'       => (string)($d['url'] ?? ''),
            'passcode'  => (string)($d['passcode'] ?? ''),
            'expiresAt' => (int)($d['expires_at'] ?? 0),
        ]);
    }

    hi_out(400, '未知的 act：' . $act);
} catch (Throwable $e) {
    hi_out(-1, $e->getMessage(), null);
}
