<?php
/**
 * 酷狗音乐直链解析（网页试听链路）
 *
 * 链路：
 *   1) 搜索   complexsearch.kugou.com/v2/search/song   歌名 → album_audio_id(ID)
 *   2) 元数据 wwwapi.kugou.com/play/songinfo             → play_url 直链 + trans_param
 *   3) 直链   webfs.kugou.com/...                       免 Cookie 直连下载
 *
 * 签名（搜索与 songinfo 同一密钥）：
 *   signature = md5( SECRET . 按 key 字典序拼接的 "key=value" . SECRET )
 *   SECRET = NVPh5oo715z5DIWAeQlhMDsWXXQV4hwt
 *
 * ⚠ 重要：拿到的音频是「试听片段」，不是整首。
 *   片段区间见 songinfo 返回的 data.trans_param.hash_offset：
 *     start_ms / end_ms = 片段在原曲中的时间区间
 *     end_byte           = 片段字节数 - 1
 *   片段时长 = end_ms - start_ms，长度随歌曲而变（实测有 60 秒、101.6 秒等）。
 *   注意 MP3 的 Xing/Info 头声明的是「原整首」的帧数与字节数，
 *   所以 ffprobe / mutagen 报出的 duration 是原曲全长，会误判成全歌；
 *   真实可播放长度必须实际解码，或直接读 hash_offset。
 *
 * 用法：
 *   ?kw=芒种                 按歌名搜索并取第一条
 *   ?kw=芒种&pick=2           取搜索结果第 2 条
 *   ?id=252666919             直接按 album_audio_id 取
 *   ?url=https://www.kugou.com/share/xxxx.html   从分享页解析
 *   ?mv=青花瓷                解析 MV（搜索 → 取 hash → 换各清晰度直链）
 *   ?mvid=<mv_hash>           直接按 MV hash 解析
 *   &format=json              输出 JSON（默认）
 *   &format=html              输出可点击的链接列表
 */

const SIGN_SECRET = 'NVPh5oo715z5DIWAeQlhMDsWXXQV4hwt';
const SEARCH_API  = 'https://complexsearch.kugou.com/v2/search/song';
const SONGINFO_API = 'https://wwwapi.kugou.com/play/songinfo';
const MV_SEARCH_API = 'https://mobileservice.kugou.com/api/v3/search/mv';
const MV_TRACKER_API = 'http://trackermv.kugou.com/interface/index';

/** 登录态 token / userid：仅用于换取直链，接口本身不校验 Cookie */
const KG_TOKEN  = '8b26eaf63af49b1a6330bc98e65cee0d089a8ef201ff88d0cc2ab65d119b73d3';
const KG_USERID = '28224996';

const KG_MID  = '825ee485d0066d506785a4e0f13fa531';
const KG_UUID = '825ee485d0066d506785a4e0f13fa531';
const KG_DFID = '2ULLBG2Imj6g16yEmV26lXnb';

/** 生成 signature */
function build_signature(array $params): string
{
    ksort($params, SORT_STRING);
    $raw = SIGN_SECRET;
    foreach ($params as $k => $v) {
        $raw .= $k . '=' . $v;
    }
    return md5($raw . SIGN_SECRET);
}

/** 通用 GET 请求 */
function http_get(string $url, array $headers = []): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER     => array_merge([
            'Accept: application/json, text/javascript, */*; q=0.01',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/158.0.0.0 Safari/537.36',
        ], $headers),
    ]);
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        throw new RuntimeException('请求失败：' . $err);
    }
    return $body;
}

/** 歌名搜索，返回结果列表 */
function kg_search(string $keyword, int $limit = 20): array
{
    $t = (int)(microtime(true) * 1000);
    $params = [
        'callback'         => 'callback123',
        'keyword'          => $keyword,
        'page'             => 1,
        'pagesize'         => $limit,
        'bitrate'          => 0,
        'isfuzzy'          => 0,
        'tag'              => 'em',
        'inputtype'        => 0,
        'platform'         => 'WebFilter',
        'userid'           => -1,
        'clientver'        => 2000,
        'iscorrection'     => 1,
        'privilege_filter' => 0,
        'srcappid'         => 2919,
        'clienttime'       => $t,
        'mid'              => $t,
        'uuid'             => $t,
        'dfid'             => '-',
    ];
    // 搜索接口签名用同一密钥，但参数表与 songinfo 不同
    $signSrc = SIGN_SECRET;
    foreach ([
        'bitrate=0', 'callback=callback123', 'clienttime=' . $t, 'clientver=2000', 'dfid=-',
        'inputtype=0', 'iscorrection=1', 'isfuzzy=0', 'keyword=' . $keyword, 'mid=' . $t,
        'page=1', 'pagesize=' . $limit, 'platform=WebFilter', 'privilege_filter=0',
        'srcappid=2919', 'tag=em', 'userid=-1', 'uuid=' . $t,
    ] as $kv) {
        $signSrc .= $kv;
    }
    $params['signature'] = strtoupper(md5($signSrc . SIGN_SECRET));

    $body = http_get(SEARCH_API . '?' . http_build_query($params));
    $json = json_decode(substr($body, strpos($body, '(') + 1, strrpos($body, ')') - strpos($body, '(') - 1), true);
    if (!is_array($json)) {
        throw new RuntimeException('搜索返回解析失败');
    }
    return $json['data']['lists'] ?? [];
}

/** songinfo 原始数据（供歌词等按需取用） */
$KG_RAW = [];

/** 取 songinfo 元数据与直链 */
function kg_songinfo(string $albumAudioId): array
{
    $params = [
        'srcappid'              => 2919,
        'clientver'             => 20000,
        'clienttime'            => (int)(microtime(true) * 1000),
        'mid'                   => KG_MID,
        'uuid'                  => KG_UUID,
        'dfid'                  => KG_DFID,
        'appid'                 => 1014,
        'platid'                => 4,
        'album_audio_id'        => $albumAudioId,
        'userid'                => KG_USERID,
        'token'                 => KG_TOKEN,
    ];
    $params['signature'] = build_signature($params);

    $body = http_get(SONGINFO_API . '?' . http_build_query($params));
    $json = json_decode($body, true);
    if (!is_array($json)) {
        throw new RuntimeException('songinfo 返回解析失败');
    }
    // songinfo 用 status/err_code 判定，不是 success
    $ok = isset($json['status']) ? (int)$json['status'] === 1 : !empty($json['success']);
    if (!$ok || empty($json['data'])) {
        $msg = (string)($json['msg'] ?? $json['message'] ?? '');
        $err = $json['err_code'] ?? $json['code'] ?? '?';
        throw new RuntimeException('songinfo 无数据：' . ($msg !== '' ? $msg : 'code=' . $err));
    }
    $GLOBALS['KG_RAW'] = $json['data'];
    return $json['data'];
}

/** 从酷狗分享页解析 album_audio_id */
function parse_share_page(string $url): string
{
    $html = http_get($url);
    if (preg_match('~"encode_album_audio_id"\s*:\s*"([^"]+)"~', $html, $m)) {
        return $m[1];
    }
    throw new RuntimeException('分享页未找到 encode_album_audio_id');
}

/**
 * MV 搜索：mobileservice.kugou.com/api/v3/search/mv
 * 该接口不需要签名，返回 MV 的 hash（注意：不是歌曲 hash）
 */
function kg_mv_search(string $keyword, int $limit = 10): array
{
    $body = http_get(MV_SEARCH_API . '?' . http_build_query([
        'keyword'  => $keyword,
        'page'     => 1,
        'pagesize' => $limit,
    ]));
    $json = json_decode($body, true);
    if (!is_array($json) || (int)($json['status'] ?? 0) !== 1) {
        throw new RuntimeException('MV 搜索失败');
    }
    return $json['data']['info'] ?? [];
}

/**
 * MV 直链解析
 * cmd=100 → 各清晰度 mp4（sq/rq/hd/sd）
 * cmd=103 → mkv
 * 两者的 key = md5(大写 hash + 'kugoumvcloud')
 */
function kg_mv_links(string $mvHash): array
{
    $hash = strtoupper($mvHash);
    $key  = md5($hash . 'kugoumvcloud');

    $body = http_get(MV_TRACKER_API . '?' . http_build_query([
        'cmd'    => 100,
        'hash'   => $hash,
        'key'    => $key,
        'pid'    => 6,
        'ext'    => 'mp4',
        'ismp3'  => 0,
    ]));
    $json = json_decode($body, true);
    if (!is_array($json) || (int)($json['status'] ?? 0) !== 1) {
        throw new RuntimeException('MV 直链获取失败');
    }

    $qualityMap = ['sq' => '超清', 'rq' => '高清', 'hd' => '高清', 'sd' => '标清'];
    $qualities = [];
    $duration  = 0;
    foreach ($json['mvdata'] ?? [] as $keyName => $q) {
        if (empty($q['downurl'])) {
            continue;
        }
        $qualities[$keyName] = [
            'label'    => $qualityMap[$keyName] ?? strtoupper($keyName),
            'url'      => $q['downurl'],
            'filesize' => (int)($q['filesize'] ?? 0),
            'bitrate'  => (int)($q['bitrate'] ?? 0),
            'duration' => round((int)($q['timelength'] ?? 0) / 1000, 3),
        ];
        if ($duration <= 0) {
            $duration = (int)($q['timelength'] ?? 0);
        }
    }
    // 清晰度从高到低（输出为数组，保证 JSON 是列表）
    uksort($qualities, function ($a, $b) {
        $order = ['sq' => 0, 'rq' => 1, 'hd' => 2, 'sd' => 3];
        return ($order[$a] ?? 9) <=> ($order[$b] ?? 9);
    });
    $qualities = array_values($qualities);

    // mkv（cmd=103）
    $mkvUrl = '';
    $mkvSize = 0;
    try {
        $mkvBody = http_get(MV_TRACKER_API . '?' . http_build_query([
            'cmd'   => 103,
            'hash'  => $hash,
            'key'   => $key,
            'pid'   => 6,
            'ext'   => 'mp4',
            'ismp3' => 0,
        ]));
        $mkvJson = json_decode($mkvBody, true);
        if (is_array($mkvJson) && (int)($mkvJson['status'] ?? 0) === 1) {
            // 注意：reset() 需要引用变量，不能直接传表达式
            $mkvData = $mkvJson['data'] ?? [];
            if (is_array($mkvData) && $mkvData) {
                $first = reset($mkvData);
                if (is_array($first) && !empty($first['downurl'])) {
                    $mkvUrl  = $first['downurl'];
                    $mkvSize = (int)($first['filesize'] ?? 0);
                }
            }
        }
    } catch (Throwable $e) {
        // mkv 取不到不影响 mp4
    }

    return [
        'singer'    => (string)($json['singer'] ?? ''),
        'songName'  => (string)($json['songname'] ?? ''),
        'duration'  => $duration,
        'qualities' => $qualities,
        'mkvUrl'    => $mkvUrl,
        'mkvBytes'  => $mkvSize,
    ];
}

/** 整理 MV 搜索结果为统一结构 */
function build_mv_result(array $mv, array $links, array $candidates = []): array
{
    // 搜索信息缺失时（如按 mvid 直取）用接口返回的歌曲名/歌手兜底
    $title  = trim((string)($mv['filename'] ?? '')) ?: trim((string)($links['songName'] ?? ''));
    $singer = trim((string)($mv['singername'] ?? '')) ?: trim((string)($links['singer'] ?? ''));
    $mvHash = (string)($mv['hash'] ?? '');

    return [
        'code'    => 0,
        'message' => 'ok',
        'data'    => [
            'type'       => 'mv',
            'title'      => $title,
            'singer'     => $singer,
            'mvHash'     => $mvHash,
            'duration'   => (int)($mv['duration'] ?? 0) ?: round((int)($links['duration'] ?? 0) / 1000),
            'img'        => str_replace('{size}', '300', (string)($mv['imgurl'] ?? '')),
            'albumId'    => (string)($mv['album_id'] ?? ''),
            'qualities'  => $links['qualities'],
            'mkvUrl'     => $links['mkvUrl'],
            'mkvBytes'   => $links['mkvBytes'],
            'pageUrl'    => 'https://www.kugou.com/#search/mv/' . rawurlencode($title),
            'warning'    => 'MV 直链由 trackermv.kugou.com 换出，各清晰度以接口实际返回为准。',
            'candidates' => $candidates,
        ],
    ];
}

/** 整理成统一结构 */
function build_result(array $d): array
{
    $tp  = $d['trans_param'] ?? [];
    $off = $tp['hash_offset'] ?? [];

    $fullMs   = (int)($d['timelength'] ?? 0);
    $clipMs   = max(0, (int)($off['end_ms'] ?? 0) - (int)($off['start_ms'] ?? 0));
    $clipByte = (int)($off['end_byte'] ?? 0) - (int)($off['start_byte'] ?? 0) + 1;

    return [
        'code'    => 0,
        'message' => 'ok',
        'data'    => [
            'songName'     => trim($d['song_name'] ?? ''),
            'artist'       => trim($d['author_name'] ?? ''),
            'albumName'    => trim($d['album_name'] ?? ''),
            'albumId'      => (string)($d['album_id'] ?? ''),
            'hash'         => (string)($d['hash'] ?? ''),
            'albumAudioId' => (string)($d['album_audio_id'] ?? ''),
            'img'          => str_replace('{size}', '300', (string)($d['sizable_cover'] ?? $d['img'] ?? '')),
            'bitrate'      => (int)($d['bitrate'] ?? 0),

            'fullDuration' => round($fullMs / 1000, 3),
            'clipStart'    => round((int)($off['start_ms'] ?? 0) / 1000, 3),
            'clipDuration' => round($clipMs / 1000, 3),
            'clipEnd'      => round(((int)($off['start_ms'] ?? 0) + $clipMs) / 1000, 3),
            'clipBytes'    => $clipByte,
            'clipPercent'  => $fullMs > 0 ? round($clipMs / $fullMs * 100, 1) : 0,

            'playUrl'      => (string)($d['play_url'] ?? ''),
            'backupUrl'    => (string)($d['play_backup_url'] ?? ''),
            'hasMv'        => !empty($d['have_mv']),
            'videoId'      => (string)($d['video_id'] ?? ''),
            'pageUrl'      => 'https://www.kugou.com/song/#hash=' . ($d['hash'] ?? ''),
            'warning'      => '这是试听片段，不是整首；MP3 头里标注的时长是原曲全长，属于误导。',
        ],
    ];
}

/** 输出 HTML */
function render_html(array $result): void
{
    header('Content-Type: text/html; charset=utf-8');
    $css = <<<'CSS'
<style>
*{box-sizing:border-box;}
body{margin:0;padding:26px;background:#fbfcfe;color:#1e293b;
  font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;}
.meta{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:18px 20px;
  box-shadow:0 4px 14px rgba(99,102,241,.06);margin-bottom:16px;}
.song{font-size:19px;font-weight:700;margin:0 0 8px;}
.badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;
  background:linear-gradient(135deg,rgba(99,102,241,.12),rgba(236,72,153,.12));color:#4f46e5;}
.artist{color:#64748b;font-size:13px;margin-left:8px;}
.page{font-size:12px;margin-top:10px;word-break:break-all;}
.page a{color:#6366f1;text-decoration:none;}
.warn{background:#fffbeb;border:1px solid #fde68a;border-left:4px solid #f59e0b;
  border-radius:10px;padding:14px 18px;font-size:13px;color:#92400e;margin-bottom:16px;}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:16px;}
.cell{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px;}
.cell .k{font-size:12px;color:#94a3b8;}
.cell .v{font-size:16px;font-weight:650;margin-top:4px;}
.links{display:flex;flex-direction:column;gap:10px;}
.link{display:flex;align-items:center;gap:14px;background:#fff;border:1px solid #e2e8f0;
  border-radius:12px;padding:14px 18px;box-shadow:0 3px 10px rgba(15,23,42,.04);}
.level{font-size:13px;font-weight:650;min-width:76px;}
.size{font-size:12px;color:#94a3b8;min-width:86px;}
.btn{display:inline-block;padding:7px 16px;border-radius:8px;font-size:12px;font-weight:600;
  color:#fff;text-decoration:none;background:linear-gradient(135deg,#6366f1,#8b5cf6);}
.btn:hover{filter:brightness(1.08);}
.btn.alt{background:#f1f5f9;color:#64748b;}
.error{background:#fff;border:1px solid #fecaca;border-left:4px solid #ef4444;
  border-radius:10px;padding:16px 18px;color:#b91c1c;font-size:14px;}
</style>
CSS;
    echo '<html lang="zh-CN"><head><meta charset="utf-8"><title>酷狗直链</title>' . $css . '</head><body>';
    if ($result['code'] !== 0 || !$result['data']) {
        echo '<div class="error">解析失败：' . htmlspecialchars((string)$result['message'], ENT_QUOTES, 'UTF-8') . '</div>';
    } else {
        $d = $result['data'];
        if (($d['type'] ?? '') === 'mv') {
            echo '<div class="meta">';
            echo '<p class="song">' . htmlspecialchars($d['title'] ?: '未知 MV', ENT_QUOTES, 'UTF-8')
               . '<span class="badge">MV</span>'
               . '<span class="artist">' . htmlspecialchars($d['singer'], ENT_QUOTES, 'UTF-8') . '</span></p>';
            echo '<div class="page">MV hash：' . htmlspecialchars($d['mvHash'], ENT_QUOTES, 'UTF-8') . '</div>';
            echo '</div>';

            echo '<div class="warn">⚠ ' . htmlspecialchars($d['warning'], ENT_QUOTES, 'UTF-8') . '</div>';

            echo '<div class="links">';
            foreach ($d['qualities'] as $q) {
                echo '<div class="link"><span class="level">' . htmlspecialchars($q['label'], ENT_QUOTES, 'UTF-8') . '</span>'
                   . '<span class="size">' . format_size($q['filesize']) . ' / ' . round($q['bitrate'] / 1000) . ' kbps</span>'
                   . '<a class="btn" target="_blank" href="' . htmlspecialchars($q['url'], ENT_QUOTES, 'UTF-8') . '">直链</a></div>';
            }
            if ($d['mkvUrl']) {
                echo '<div class="link"><span class="level">MKV</span>'
                   . '<span class="size">' . format_size($d['mkvBytes']) . '</span>'
                   . '<a class="btn" target="_blank" href="' . htmlspecialchars($d['mkvUrl'], ENT_QUOTES, 'UTF-8') . '">直链</a></div>';
            }
            echo '</div>';
            echo '</body></html>';
            return;
        }

        echo '<div class="meta">';
        echo '<p class="song">' . htmlspecialchars($d['songName'] ?: '未知歌曲', ENT_QUOTES, 'UTF-8')
           . '<span class="badge">' . htmlspecialchars($d['bitrate'] . ' kbps', ENT_QUOTES, 'UTF-8') . '</span>'
           . '<span class="artist">' . htmlspecialchars($d['artist'], ENT_QUOTES, 'UTF-8') . '</span></p>';
        echo '<div class="page">歌曲页：<a target="_blank" href="' . htmlspecialchars($d['pageUrl'], ENT_QUOTES, 'UTF-8') . '">'
           . htmlspecialchars($d['pageUrl'], ENT_QUOTES, 'UTF-8') . '</a></div>';
        echo '</div>';

        echo '<div class="warn">⚠ ' . htmlspecialchars($d['warning'], ENT_QUOTES, 'UTF-8')
           . '<br>本片段取自 <b>' . $d['clipStart'] . 's ~ ' . $d['clipEnd'] . 's</b>，'
           . '占整首 <b>' . $d['clipPercent'] . '%</b>。</div>';

        echo '<div class="grid">';
        echo '<div class="cell"><div class="k">整首时长</div><div class="v">' . $d['fullDuration'] . ' s</div></div>';
        echo '<div class="cell"><div class="k">试听片段时长</div><div class="v">' . $d['clipDuration'] . ' s</div></div>';
        echo '<div class="cell"><div class="k">片段大小</div><div class="v">' . format_size($d['clipBytes']) . '</div></div>';
        echo '<div class="cell"><div class="k">码率</div><div class="v">' . $d['bitrate'] . ' kbps</div></div>';
        echo '</div>';

        echo '<div class="links">';
        echo '<div class="link"><span class="level">试听直链</span>'
           . '<span class="size">' . format_size($d['clipBytes']) . '</span>'
           . '<a class="btn" target="_blank" href="' . htmlspecialchars($d['playUrl'], ENT_QUOTES, 'UTF-8') . '">直链</a>';
        if ($d['backupUrl']) {
            echo '<a class="btn alt" target="_blank" href="' . htmlspecialchars($d['backupUrl'], ENT_QUOTES, 'UTF-8') . '">备用</a>';
        }
        echo '</div>';
        echo '</div>';
    }
    echo '</body></html>';
}

/** 格式化大小 */
function format_size($bytes): string
{
    $n = (float)$bytes;
    if ($n >= 1048576) return number_format($n / 1048576, 2) . ' MB';
    if ($n >= 1024)    return number_format($n / 1024, 1) . ' KB';
    return $n . ' B';
}

// ---- 入口 ----
header('Access-Control-Allow-Origin: *');
$format = strtolower($_GET['format'] ?? 'json');

try {
    $albumAudioId = '';
    $candidates    = [];

    // ---- MV 分支 ----
    if (!empty($_GET['mv']) || !empty($_GET['mvid'])) {
        $mvCands = [];
        $chosen  = [];
        if (!empty($_GET['mvid'])) {
            $mvHash = trim((string)$_GET['mvid']);
        } else {
            $keyword = trim((string)$_GET['mv']);
            $pick    = max(1, (int)($_GET['pick'] ?? 1));
            $mvList  = kg_mv_search($keyword);
            if (!$mvList) {
                throw new RuntimeException('没有搜索到 MV：' . $keyword);
            }
            $chosen = $mvList[min($pick, count($mvList)) - 1];
            $mvHash = (string)$chosen['hash'];
            foreach ($mvList as $m) {
                $mvCands[] = [
                    'title' => trim((string)$m['filename']) . ' - ' . trim((string)$m['singername']),
                    'id'    => (string)$m['hash'],
                    'dur'   => (int)$m['duration'],
                ];
            }
        }
        $links  = kg_mv_links($mvHash);
        if (empty($chosen['hash'])) {
            $chosen['hash'] = $mvHash;
        }
        $result = build_mv_result($chosen, $links, $mvCands);
    } elseif (!empty($_GET['id'])) {
        $albumAudioId = trim((string)$_GET['id']);
    } elseif (!empty($_GET['url'])) {
        $albumAudioId = parse_share_page(trim((string)$_GET['url']));
    } elseif (!empty($_GET['kw'])) {
        $keyword = trim((string)$_GET['kw']);
        $pick    = max(1, (int)($_GET['pick'] ?? 1));
        $list    = kg_search($keyword);
        if (!$list) {
            throw new RuntimeException('没有搜索到歌曲：' . $keyword);
        }
        $chosen = $list[min($pick, count($list)) - 1];
        // 搜索结果的 ID / MixSongID 即 album_audio_id
        $albumAudioId = (string)($chosen['ID'] ?: ($chosen['MixSongID'] ?? ''));
        if ($albumAudioId === '') {
            throw new RuntimeException('搜索结果缺少 album_audio_id');
        }
        foreach ($list as $s) {
            $candidates[] = [
                'title'  => strip_tags((string)$s['SongName']) . ' - ' . strip_tags((string)$s['SingerName']),
                'id'     => (string)$s['ID'],
                'hash'   => (string)$s['FileHash'],
                'album'  => (string)$s['AlbumName'],
                'dur'    => (int)$s['Duration'],
            ];
        }
    } else {
        throw new InvalidArgumentException(
            '缺少参数。用法：?kw=歌名 / ?id=album_audio_id / ?url=分享页地址 / ?mv=MV名 / ?mvid=MV hash'
        );
    }

    if (empty($_GET['mv']) && empty($_GET['mvid'])) {
        $result = build_result(kg_songinfo($albumAudioId));
        if ($candidates) {
            $result['data']['candidates'] = $candidates;
        }
        if (!empty($_GET['lyrics']) && $result['data']) {
            $result['data']['lyrics'] = (string)($GLOBALS['KG_RAW']['lyrics'] ?? '');
        }
    }
} catch (Throwable $e) {
    $result = ['code' => -1, 'message' => $e->getMessage(), 'data' => null];
}

if ($format === 'html') {
    render_html($result);
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
}
