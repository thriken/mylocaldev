<?php
/**
 * 网易云音乐 — JSON 接口（供 index.html 前端 fetch）
 *
 * 用法：
 *   ?act=info&id=2164374962   歌曲信息 + 歌词
 *   ?act=url&id=2164374962    mp3 真实地址 + 是否可用
 *
 * ⚠ 解析 outer/url 时固定不跟随跳转：跟随会被火山 CDN 判为
 *    "Not Allowed For mXXX.music.126.net" 返回 403，
 *    不跟随、直接请求 Location 则是 200。
 */

$act = isset($_GET['act']) ? (string)$_GET['act'] : 'info';
$id  = isset($_GET['id']) ? trim((string)$_GET['id']) : '';
$id  = preg_replace('/\.mp3$/i', '', (string)preg_replace('#/.*$#', '', $id));
$id  = trim((string)$id);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store');

if ($id === '' || !ctype_digit($id)) {
    echo json_encode(['code' => 400, 'message' => 'id 非法', 'data' => null], JSON_UNESCAPED_UNICODE);
    exit;
}

const WY_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/158.0.0.0 Safari/537.36';

/** GET 请求 */
function wy_get(string $url, array $headers = []): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => array_merge(['User-Agent: ' . WY_UA], $headers),
    ]);
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        throw new RuntimeException('请求失败：' . $err);
    }
    return $body;
}

/**
 * 取 outer/url 的 Location（不跟随跳转）
 *
 * ⚠ Location 有两种形态：
 *    - mXXX.music.126.net/...   有效 CDN 地址
 *    - music.163.com/404       无外链直链时的占位（仍返回 302）
 *   必须按 host 区分，不能只看状态码。
 */
function wy_location(string $id): string
{
    $src = 'http://music.163.com/song/media/outer/url?id=' . $id . '.mp3';
    $ch  = curl_init($src);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,   // 关键：跟随会 403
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
        $host = strtolower((string)parse_url($loc, PHP_URL_HOST));
        if ($host !== '' && strpos($host, 'music.126.net') !== false) {
            return $loc;
        }
        throw new RuntimeException('该歌曲暂无外链直链（网易云返回 404 占位）');
    }
    throw new RuntimeException('该歌曲暂无外链直链（outer/url 返回 ' . $code . '）');
}

/** 毫秒时间戳 → Y-m-d */
function wy_date($ms): string
{
    if (!is_numeric($ms) || (int)$ms <= 0) return '';
    return date('Y-m-d', (int)($ms / 1000));
}

try {
    if ($act === 'url') {
        // ---- 直链信息 ----
        $loc = '';
        $err = '';
        try {
            $loc = wy_location($id);
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
        // 拿文件名用（信息接口拿不到就退回 id.mp3）
        $filename = $id . '.mp3';
        try {
            $detail = json_decode(wy_get(
                'http://music.163.com/api/song/detail/?id=' . $id . '&ids=%5B' . $id . '%5D'
            ), true);
            $song = $detail['songs'][0] ?? null;
            if ($song) {
                $filename = ((string)($song['artists'][0]['name'] ?? '')) . ' - '
                          . ((string)($song['name'] ?? '')) . '.'
                          . ((string)($song['bMusic']['extension'] ?? 'mp3'));
                $filename = trim($filename);
            }
        } catch (Throwable $e) {
            // 拿不到就用默认名
        }

        echo json_encode([
            'code'    => 0,
            'message' => 'ok',
            'data'    => [
                'id'       => $id,
                'hasUrl'   => $loc !== '',
                'url'      => $loc,
                'message'  => $err !== '' ? $err : '',
                'filename' => $filename,
                'fakeUrl'  => '302.php?id=' . rawurlencode($id . '/' . $id . '.mp3'),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // ---- act=info：歌曲信息 + 歌词 ----
    $detail = json_decode(wy_get(
        'http://music.163.com/api/song/detail/?id=' . $id . '&ids=%5B' . $id . '%5D'
    ), true);
    if (!is_array($detail) || empty($detail['songs'][0])) {
        throw new RuntimeException('未查到该歌曲（ID ' . $id . '），可能已下架或不存在');
    }
    $song = $detail['songs'][0];
    $album = $song['album'] ?? [];
    $bm    = $song['bMusic'] ?? [];

    // 歌词失败不影响主体
    $lyric = '';
    try {
        $ly = json_decode(wy_get(
            'http://music.163.com/api/song/lyric/?id=' . $id . '&lv=1&kv=1&tv=-1'
        ), true);
        $lyric = trim((string)($ly['lrc']['lyric'] ?? ''));
    } catch (Throwable $e) {
        $lyric = '';
    }

    echo json_encode([
        'code'    => 0,
        'message' => 'ok',
        'data'    => [
            'id'          => $id,
            'name'        => (string)($song['name'] ?? ''),
            'artist'      => (string)($song['artists'][0]['name'] ?? ''),
            'album'       => (string)($album['name'] ?? ''),
            'subType'     => (string)($album['subType'] ?? ''),
            'img'         => (string)($album['picUrl'] ?? ''),
            'publishTime' => wy_date($album['publishTime'] ?? 0),
            'size'        => (int)($bm['size'] ?? 0),
            'sr'          => (int)($bm['sr'] ?? 0),
            'bitrate'     => (int)($bm['bitrate'] ?? 0),
            'playTime'    => (int)($bm['playTime'] ?? 0),
            'extension'   => (string)($bm['extension'] ?? ''),
            'lyric'       => $lyric,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode([
        'code'    => -1,
        'message' => $e->getMessage(),
        'data'    => null,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
