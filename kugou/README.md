# kugou 模块

酷狗音乐直链解析工具，基于网页试听链路逆向，支持**歌曲试听片段直链**与 **MV 各清晰度直链**。

---

## 文件说明

### kugou.php — 解析器（核心）

单一入口，同时提供 JSON 与 HTML 两种输出。

```
http://music.local/kugou/kugou.php?kw=芒种
http://music.local/kugou/kugou.php?mv=青花瓷
```

**参数**

| 参数 | 说明 |
|------|------|
| `kw` | 歌名关键词，搜索后取第一条（可加 `&pick=N` 取第 N 条） |
| `id` | 直接按 `album_audio_id` 解析（搜索结果里的 `ID` 字段） |
| `url` | 酷狗分享页地址，自动提取 `encode_album_audio_id` |
| `mv` | MV 名称关键词，搜索后换各清晰度直链（可加 `&pick=N`） |
| `mvid` | 直接按 MV hash 解析 |
| `lyrics` | 加 `&lyrics=1` 附带歌词 |
| `format` | `json`（默认）或 `html`（可点击的链接列表） |

**链路**

1. **搜索** — `complexsearch.kugou.com/v2/search/song`，歌名 → `album_audio_id`
2. **元数据** — `wwwapi.kugou.com/play/songinfo` → `play_url` 直链 + `trans_param`
3. **直链** — `webfs.kugou.com/...`，免 Cookie 直连下载
4. **MV** — `mobileservice.kugou.com/api/v3/search/mv` 取 MV hash → `trackermv.kugou.com` 换直链

**签名算法**

搜索与 songinfo 共用同一密钥，签名可自行计算，无需抓包：

```
signature = md5( SECRET + 按 key 字典序拼接的 "key=value" + SECRET )
SECRET    = NVPh5oo715z5DIWAeQlhMDsWXXQV4hwt
```

> 搜索接口的参数表与 songinfo 不同，且 `signature` 需**大写**（`strtoupper`）。

`songinfo` 需要 `token` + `userid`，已作为常量内置（`KG_TOKEN` / `KG_USERID`）。接口本身不校验 Cookie。

---

## ⚠ 重要：拿到的是「试听片段」，不是整首

片段区间来自 `songinfo` 返回的 `data.trans_param.hash_offset`：

| 字段 | 含义 |
|------|------|
| `start_ms` / `end_ms` | 片段在原曲中的时间区间 |
| `end_byte` | 片段字节数 − 1 |

片段时长 = `end_ms - start_ms`，**长度随歌曲而变**（实测有 60 秒、101.6 秒等），并非固定 30 秒。

**Xing/Info 头会骗人**：MP3 头声明的是**原整首**的帧数与字节数，所以 `ffprobe` / `mutagen` 报出的 duration 是原曲全长（实测 216.03 s、228.65 s），而文件实际只有 960124 B / 1625541 B。只有实际解码才能得到真实长度（ffmpeg 实测 59.92 s 与 101.51 s）。

因此接口同时输出：

- `fullDuration` — 整首时长（秒）
- `clipStart` / `clipDuration` / `clipEnd` — 片段区间与时长
- `clipBytes` / `clipPercent` — 片段大小与占整首比例
- `warning` — 提示文案（前端会高亮显示）

---

## MV 直链

MV 搜索接口**不需要签名**：

```
https://mobileservice.kugou.com/api/v3/search/mv?keyword=青花瓷&page=1&pagesize=10
```

返回的 `hash` 是 **MV hash**（不是歌曲 hash），换直链用 `trackermv.kugou.com`：

| cmd | 产物 | key |
|-----|------|-----|
| `100` | 各清晰度 mp4（`sq` 超清 / `rq` 高清 / `hd` 高清 / `sd` 标清） | `md5(大写hash + 'kugoumvcloud')` |
| `103` | mkv | 同上 |
| `4` | mkv 直链（旧接口，key 为 `md5(大写hash + 'kgcloud')`） | — |

> `cmd=104` 已 302 失效；`cmd=25/26`（音乐直链）也已失效，仅 MV 相关 cmd 存活。

实测「青花瓷」可取 4 档 mp4 + 1 个 mkv，均返回 `206 Partial Content`，`Content-Type: video/mp4`。

---

## 已排除的路线

| 路线 | 结论 |
|------|------|
| `trackercdn.kugou.com/i/v2/?cmd=25/26` | key 需**大写** hash + `kgcloudv2`，但即使 key 正确也只返回 `status:2` 与清晰度表，无直链；`cmd=26` 恒 `Bad key` |
| `wwwapi.kugou.com/y/v2/song/get_song_url` | 返回 404 页面 |
| `www.kugou.com/yy/index.php?r=play/getdata` | 301 跳转，接口已下线 |
| 拿 Cookie 再请求 | 音频域**不需要** Cookie，HAR 中音频请求的 `cookies` 为空 |
| 改 `play_url` 的 hash 段或时间戳段 | 403，URL 防篡改（但约 15 小时前签发的仍可用，CDN `Cache-Control: max-age=31536000`） |
| 用 `mixsongid` 代替 `album_audio_id` | `err_code 20010` |
| 只传 `hash` 给 songinfo | `status=1` 但无 `play_url` |

---

## index.html — 前端页面

现代卡片式布局，原生 JS（无 layui / jQuery 依赖），通过 `fetch` 调 JSON 接口。

三个输入入口：按歌名 / 按分享链接 / 解析 MV。回车即可提交。

结果区展示封面、清晰度与歌手标签、hash、五格统计（整首时长、片段时长、片段区间、片段大小、占整首比例）、试听片段警告框、直链与备用链按钮，以及可点击切换的候选列表。

---

## ref/1.har — 逆向原始抓包

签名算法与各接口参数表的推导依据，含完整 `songinfo` 请求与 `webfs` 音频请求。仅作参考留存，不参与运行。

---

## 依赖

- **PHP 8.0+**（`curl` 扩展）
- 无需任何第三方库

## 注意事项

本工具仅供学习逆向分析与技术研究使用。下载内容版权归属原权利人，请勿用于商业用途或超出个人学习范围。
