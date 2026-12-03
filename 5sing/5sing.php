<?php
/**
 * 5sing（酷狗原创）歌曲直链解析
 *
 * 歌曲页： https://5sing.kugou.com/yc/1643163.html   （/yc/ = 原创，/fc/ = 翻唱，/bz/ = 伴奏）
 * 主接口： GET https://5sservice.kugou.com/song/getsongurl （需签名，含歌名/歌手）
 * 备用：   GET http://mobileapi.5sing.kugou.com/song/getSongUrl （免签名，仅直链，仅支持 HTTP）
 * 签名：   md5( SECRET . 按 key 字典序拼接的 "key=value" . SECRET )
 *          SECRET = 5uytoxQewcvIc1gn1PlNF0T2jbbOzRl5
 * 返回：   data.squrl / data.hqurl / data.lqurl（另有 *_backup 备用直链）
 *
 * 用法：
 *   ?url=https://5sing.kugou.com/yc/1643163.html
 *   ?id=1643163&t=yc
 *   ?url=...&format=json     强制 JSON（默认）
 *   ?url=...&format=html     输出可点击的链接列表
 */

const SIGN_SECRET   = '5uytoxQewcvIc1gn1PlNF0T2jbbOzRl5';
const API_ENDPOINT  = 'https://5sservice.kugou.com/song/getsongurl';
const MOBILE_ENDPOINT = 'http://mobileapi.5sing.kugou.com/song/getSongUrl';

/** 固定设备参数（与抓包一致） */
function device_params(): array
{
    return [
        'appid'    => 2918,
        'clientver'=> 1000,
        'dfid'     => '2ULLBG2Imj6g16yEmV26lXnb',
        'mid'      => '825ee485d0066d506785a4e0f13fa531',
        'uuid'     => '825ee485d0066d506785a4e0f13fa531',
        'version'  => '6.6.72',
    ];
}

/** 歌曲类型中文名 */
function type_label(string $type): string
{
    $map = ['yc' => '原创', 'fc' => '翻唱', 'bz' => '伴奏'];
    return $map[$type] ?? $type;
}

/** 从输入中解析 songid 与 songtype */
function parse_song_input(array $get): array
{
    $id   = isset($get['id']) ? trim((string)$get['id']) : '';
    $type = isset($get['t'])  ? strtolower(trim((string)$get['t'])) : 'yc';

    if (!empty($get['url'])) {
        $url = trim((string)$get['url']);
        // 兼容 http/https、带 query、带 /m/ 的移动版路径
        if (preg_match('~/(yc|fc|bz)/(\d+)~i', $url, $m)) {
            $type = strtolower($m[1]);
            $id   = $m[2];
        }
    }

    return [$id, $type];
}

/** 生成 signature */
function build_signature(array $params): string
{
    ksort($params, SORT_STRING);
    $raw = SIGN_SECRET;
    foreach ($params as $k => $v) {
        $raw .= $k . '=' . $v;
    }
    $raw .= SIGN_SECRET;
    return md5($raw);
}

/** 通用 GET JSON 请求 */
function http_get_json(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json, text/javascript, */*; q=0.01',
            'Origin: https://5sing.kugou.com',
            'Referer: https://5sing.kugou.com/',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/158.0.0.0 Safari/537.36',
        ],
    ]);
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('请求失败：' . $err);
    }
    $json = json_decode($body, true);
    if (!is_array($json)) {
        throw new RuntimeException('接口返回非 JSON：' . mb_substr($body, 0, 200));
    }
    return $json;
}

/** 主接口：签名版，含歌名/歌手信息 */
function fetch_song_data(string $id, string $type): array
{
    $params = device_params();
    $params['clienttime'] = (int)(microtime(true) * 1000);
    $params['songid']     = $id;
    $params['songtype']   = $type;
    $params['signature']  = build_signature($params);

    return http_get_json(API_ENDPOINT . '?' . http_build_query($params));
}

/** 备用接口：移动版免签名，仅返回直链与大小（无歌名/歌手） */
function fetch_mobile_data(string $id, string $type): array
{
    $url = MOBILE_ENDPOINT . '?' . http_build_query([
        'songid'   => $id,
        'songtype' => $type,
    ]);
    return http_get_json($url);
}

/** 格式化文件大小 */
function format_size($bytes): string
{
    $n = (float)$bytes;
    if ($n >= 1048576) return number_format($n / 1048576, 2) . ' MB';
    if ($n >= 1024)    return number_format($n / 1024, 1) . ' KB';
    return $n . ' B';
}

/** 整理成统一的直链列表 */
function build_result(array $response, string $id, string $type, string $source = 'signed'): array
{
    if (empty($response['success']) || empty($response['data'])) {
        return [
            'code'    => $response['code'] ?? -1,
            'message' => ($response['message'] ?? '') ?: ($response['msg'] ?? '接口返回为空'),
            'data'    => null,
        ];
    }

    $d = $response['data'];
    $levels = [
        'sq' => ['label' => '超高音质', 'url' => 'squrl', 'size' => 'sqsize', 'ext' => 'sqext', 'backup' => 'squrl_backup'],
        'hq' => ['label' => '高音质',   'url' => 'hqurl', 'size' => 'hqsize', 'ext' => 'hqext', 'backup' => 'hqurl_backup'],
        'lq' => ['label' => '普通音质', 'url' => 'lqurl', 'size' => 'lqsize', 'ext' => 'lqext', 'backup' => 'lqurl_backup'],
    ];

    $links = [];
    foreach ($levels as $key => $cfg) {
        if (empty($d[$cfg['url']])) {
            continue;
        }
        $links[] = [
            'level'    => $key,
            'label'    => $cfg['label'],
            'url'      => $d[$cfg['url']],
            'backup'   => $d[$cfg['backup']] ?? '',
            'size'     => (int)($d[$cfg['size']] ?? 0),
            'sizeText' => format_size($d[$cfg['size']] ?? 0),
            'ext'      => $d[$cfg['ext']] ?? 'mp3',
        ];
    }

    return [
        'code'    => 0,
        'message' => 'ok',
        'data'    => [
            'songid'   => $d['songid'] ?? $id,
            'songtype' => $d['songtype'] ?? $type,
            'typeName' => type_label($d['songtype'] ?? $type),
            'songName' => trim($d['songName'] ?? ''),
            'artist'   => trim($d['user']['NN'] ?? ''),
            'source'   => $source,
            'pageUrl'  => 'https://5sing.kugou.com/' . ($d['songtype'] ?? $type) . '/' . ($d['songid'] ?? $id) . '.html',
            'links'    => $links,
        ],
    ];
}

/** 输出 HTML 链接列表 */
function render_html(array $result): void
{
    header('Content-Type: text/html; charset=utf-8');
    $css = <<<'CSS'
<style>
*{box-sizing:border-box;}
body{margin:0;padding:26px;background:#fbfcfe;color:#1e293b;
  font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;}
.meta{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:18px 20px;
  box-shadow:0 4px 14px rgba(99,102,241,.06);margin-bottom:18px;}
.song{font-size:19px;font-weight:700;margin:0 0 8px;}
.badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;
  background:linear-gradient(135deg,rgba(99,102,241,.12),rgba(236,72,153,.12));color:#4f46e5;}
.artist{color:#64748b;font-size:13px;margin-left:8px;}
.source{font-size:11px;color:#94a3b8;margin-left:10px;}
.page{font-size:12px;margin-top:10px;word-break:break-all;}
.page a{color:#6366f1;text-decoration:none;}
.links{display:flex;flex-direction:column;gap:10px;}
.link{display:flex;align-items:center;gap:14px;background:#fff;border:1px solid #e2e8f0;
  border-radius:12px;padding:14px 18px;box-shadow:0 3px 10px rgba(15,23,42,.04);}
.level{font-size:13px;font-weight:650;min-width:76px;}
.size{font-size:12px;color:#94a3b8;min-width:70px;}
.btn{display:inline-block;padding:7px 16px;border-radius:8px;font-size:12px;font-weight:600;
  color:#fff;text-decoration:none;background:linear-gradient(135deg,#6366f1,#8b5cf6);}
.btn:hover{filter:brightness(1.08);}
.btn.alt{background:#f1f5f9;color:#64748b;}
.error{background:#fff;border:1px solid #fecaca;border-left:4px solid #ef4444;
  border-radius:10px;padding:16px 18px;color:#b91c1c;font-size:14px;}
</style>
CSS;
    echo '<html lang="zh-CN"><head><meta charset="utf-8"><title>5sing 直链</title>' . $css . '</head><body>';
    if ($result['code'] !== 0 || !$result['data']) {
        echo '<div class="error">解析失败：' . htmlspecialchars((string)$result['message'], ENT_QUOTES, 'UTF-8') . '</div>';
    } else {
        $d = $result['data'];
        echo '<div class="meta">';
        echo '<p class="song">' . htmlspecialchars($d['songName'] ?: '未知歌曲', ENT_QUOTES, 'UTF-8')
           . '<span class="badge">' . htmlspecialchars($d['typeName'], ENT_QUOTES, 'UTF-8') . '</span>'
           . '<span class="artist">' . htmlspecialchars($d['artist'], ENT_QUOTES, 'UTF-8') . '</span>'
           . '<span class="source">' . ($d['source'] === 'mobile' ? '备用接口' : '主接口') . '</span></p>';
        echo '<div class="page">歌曲页：<a target="_blank" href="' . htmlspecialchars($d['pageUrl'], ENT_QUOTES, 'UTF-8') . '">'
           . htmlspecialchars($d['pageUrl'], ENT_QUOTES, 'UTF-8') . '</a></div>';
        echo '</div><div class="links">';
        foreach ($d['links'] as $link) {
            echo '<div class="link"><span class="level">' . htmlspecialchars($link['label'], ENT_QUOTES, 'UTF-8') . '</span>'
               . '<span class="size">' . $link['sizeText'] . '</span>'
               . '<a class="btn" target="_blank" href="' . htmlspecialchars($link['url'], ENT_QUOTES, 'UTF-8') . '">直链</a>';
            if ($link['backup']) {
                echo '<a class="btn alt" target="_blank" href="' . htmlspecialchars($link['backup'], ENT_QUOTES, 'UTF-8') . '">备用</a>';
            }
            echo '</div>';
        }
        echo '</div>';
    }
    echo '</body></html>';
}

// ---- 入口 ----
header('Access-Control-Allow-Origin: *');
$format = strtolower($_GET['format'] ?? 'json');

try {
    [$id, $type] = parse_song_input($_GET);
    if ($id === '' || !ctype_digit($id)) {
        throw new InvalidArgumentException('缺少或无效的歌曲 ID。用法：?url=https://5sing.kugou.com/yc/1643163.html 或 ?id=1643163&t=yc');
    }

    // 主接口优先（信息更全），失败则退回免签名的移动接口
    $response = null;
    $source   = '';
    $lastMsg  = '';
    foreach (['signed' => 'fetch_song_data', 'mobile' => 'fetch_mobile_data'] as $name => $fetcher) {
        try {
            $r = $fetcher($id, $type);
            if (!empty($r['success']) && !empty($r['data'])) {
                $response = $r;
                $source   = $name;
                break;
            }
            $lastMsg = ($r['message'] ?? '') ?: ($r['msg'] ?? '接口返回为空');
        } catch (Throwable $e) {
            $lastMsg = $e->getMessage();
        }
    }

    $result = $response !== null
        ? build_result($response, $id, $type, $source)
        : ['code' => -1, 'message' => $lastMsg ?: '两个接口均未返回数据', 'data' => null];
} catch (Throwable $e) {
    $result = ['code' => -1, 'message' => $e->getMessage(), 'data' => null];
}

if ($format === 'html') {
    render_html($result);
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
}
