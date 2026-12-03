# Hi 无损模块（flac.music.hi.cn）

第三方平台 **flac.music.hi.cn** 的服务端代理：搜索歌曲 → 取回 FLAC 无损 / Hi-Res 音频直链 → 同步拿回 LRC 歌词。

页面入口：<http://music.local/flac/index.html>

> 原始抓包文档（搜索 / 取直链 / 取歌词三段流程的请求响应样本）在仓库根目录 [README.md](../README.md)。

---

## 文件说明

### flac.php — 上游代理（核心）

```
http://music.local/flac/flac.php?act=search&keyword=芒种&platform=kuwo&page=1&size=20
http://music.local/flac/flac.php?act=url&platform=kuwo&songid=70136644&format=flac&bitrate=2000&time=1796279977&sign=...
http://music.local/flac/flac.php?act=lyric&platform=kuwo&songid=70136644&time=1796279977&sign=...
```

**参数**

| 参数 | 适用 | 说明 |
|------|------|------|
| `act` | 全部 | `search` / `url` / `lyric` |
| `keyword` | search | 搜索关键词，非空 |
| `platform` | 全部 | `kuwo` 酷我（默认，实测可用）/ `wyy` 网易云（上游当前无数据） |
| `page` / `size` | search | 页码与条数，`size` 上限 50 |
| `songid` | url / lyric | 歌曲 id，来自搜索结果 |
| `format` / `bitrate` | url | 音质档位，来自搜索结果的 `minfo` |
| `time` / `sign` | url / lyric | **搜索结果原样回传**，缺失直接报错 |

**输出**

统一为 `{code, message, data}`。`data` 结构：

- `act=search` → `total`、`list[]`；每项含 `id` `name` `artist` `albumName` `pic` `duration` `link` `hasHQ` `hasSQ` `time` `sign`，以及 `minfo[]`（`format` / `bitrate` / `size` / `label`，`label` 为 `FLAC` / `Hi-Res` / `标准`）
- `act=url` → `url` `format` `bitrate` `duration` `songid`
- `act=lyric` → `lyric`（LRC 纯文本）

---

## 上游接口与实测要点

| 事项 | 结论 |
|------|------|
| 请求方法 | **必须 POST**。GET 一律 `{"code":-1,"msg":"搜索关键词不能为空"}` |
| 签名 | `sign` + `time` 由上游在搜索结果里下发，本模块**只透传不计算**；不带则 `{"code":-3,"msg":"请求已过期"}`（该报错实为缺参数，10 分钟前的旧签名实测仍可用） |
| 压缩 | 响应带 `Content-Encoding: gzip`，需 `CURLOPT_ENCODING=''` 自动解压 |
| 跨域 | 上游不返回 CORS 头，浏览器无法直连，必须经本代理 |
| 直链 | 指向酷我 CDN，**无需 Referer**，支持 Range，可直接 `<audio>` 播放 |
| 条数 | 上游返回条数**不固定**，通常少于请求的 `size`：同一 `size=20` 实测返回过 15 条与 20 条，`size=1` 返回空列表，`size≥30` 封顶 15 条 |

---

## index.html — 前端页面

卡片式布局 + 顶部统一导航栏，原生 JS（无 layui / jQuery 依赖）。

- 平台下拉（酷我 / 网易云）+ 关键词搜索；上游偶发返回空列表时自动重试一次
- 结果列表：封面、歌名、歌手、专辑、时长、音质标签，点击任一条解析
- 解析结果：在线播放器（preload=metadata）+ 各音质档位下载按钮 + LRC 歌词全文
- **歌词区右上角「保存 LRC」**：把 LRC 原文存成 `.lrc` 文件
  - 文件名 `歌名 - 歌手.lrc`，非法字符（`\ / : * ? " < > |`）替换为 `_`
  - 内容带 UTF-8 BOM（`EF BB BF`），Excel / 记事本打开中文不乱码
  - 前端用 `Blob` + `URL.createObjectURL` 生成下载，不经过服务端

---

## 已实测

- `keyword=芒种` → `total=3574`，首条 `id=70136644`（音阙诗听&赵方婧），三档 `flac/2000`、`mp3/320`、`mp3/128`
- `act=url` 取 flac/2000 → `other-er.kuwo.cn/.../F000002xFA973X2vpX.flac`，`fLaC` 文件头正常，`bytes=0-31` 返回 206
- `act=lyric` → 返回 1367 字节 LRC，含 `[ti:芒种]` 头部与逐行时间轴
- 页面播放器实测 `readyState=4`、`duration=216`（与接口一致）、无 error
- 直链完整性：首条 `青花瓷 (粵語版)` 的 mp3 直链 `Content-Range: bytes 0-262143/3333926`（3.18 MB），`ffprobe` 读出 `duration=208.33s`，与接口 `duration=208` 一致
- 保存 LRC：文件名 `芒种 - 音阙诗听&赵方婧.lrc`，2180 字节 / 80 行，首字节 `EF BB BF`（BOM），点击后按钮变「保存 LRC ✓」并高亮

---

## 依赖

- **PHP 8.0+**（`curl` 扩展）
- 上游平台在线即可，无需第三方库

## 注意事项

本工具仅供学习与技术研究使用。作品版权归属原作者，请勿用于商业用途或超出个人学习范围。
