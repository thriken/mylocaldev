# Hi 无损模块（flac.music.hi.cn）

第三方平台 **flac.music.hi.cn** 的服务端代理：按平台搜索 → 取回音频直链 / 夸克网盘分享 → 同步拿回 LRC 歌词。

页面入口：<http://music.local/flac/index.html>

> 原始抓包文档在仓库根目录 [README.md](../README.md)。平台映射对齐上游新版前端 `assets/index-mm-uc-v4.js?v=5`。

---

## 平台映射（与上游下拉一致）

| 下拉 | 前端值 | 搜索请求 | 后续接口 |
|------|--------|----------|----------|
| **A** | `myhkw:kw` | `platform=myhkw&type=kw` | `platform=myhkw`，`songid` 用 **`media_id`**（`myhkw:kw:<id>`） |
| **B** | `myhkw:wy` | `platform=myhkw&type=wy` | `platform=myhkw`，`songid` 用 **`media_id`**（`myhkw:wy:<id>`） |
| **K** | `kuwo` | `platform=kuwo` | `platform=kuwo`，`songid` 用 `id`；三档 `flac/2000`、`mp3/320`、`mp3/128` |
| **夸克** | `quark` | `platform=quark` | `act=getShare` 拿 `pan.quark.cn/s/...` 网盘分享；无音频直链、无歌词 |
| W（隐藏） | `wyy` | `platform=wyy` | 兼容保留，上游当前无数据 |

---

## 文件说明

### flac.php — 上游代理（核心）

```
http://music.local/flac/flac.php?act=search&keyword=芒种&platform=myhkw:kw&page=1&size=20
http://music.local/flac/flac.php?act=url&platform=myhkw:kw&songid=myhkw:kw:155391604&format=mp3&bitrate=&time=...&sign=...
http://music.local/flac/flac.php?act=lyric&platform=myhkw:wy&songid=myhkw:wy:1375935067&time=...&sign=...
http://music.local/flac/flac.php?act=share&platform=quark&songid=111914&time=...&sign=...&code=
```

**参数**

| 参数 | 适用 | 说明 |
|------|------|------|
| `act` | 全部 | `search` / `url` / `lyric` / `share` |
| `keyword` | search | 搜索关键词，非空 |
| `platform` | 全部 | 上表「前端值」，非法值回落 `myhkw:kw` |
| `page` / `size` | search | 页码与条数，`size` 上限 50 |
| `songid` | url / lyric / share | A/B 传 `media_id`，K/夸克传 `id` |
| `format` / `bitrate` | url | 音质档位，来自搜索结果的 `minfo` |
| `time` / `sign` | url / lyric / share | **搜索结果原样回传**，缺失直接报错 |
| `code` | share | 夸克提取码，通常为空 |

**输出**

统一为 `{code, message, data}`。`data` 结构：

- `act=search` → `platform` `platformName` `total` `list[]`；每项含 `id` `media_id` `upPlatform` `name` `artist` `albumName` `pic` `duration` `link` `hasHQ` `hasSQ` `minfo[]` `time` `sign`；`minfo[]` 为 `format` / `bitrate` / `size` / `label`（`FLAC` / `Hi-Res` / `标准` / `MP3`）
- `act=url` → `url` `format` `bitrate` `duration` `songid`
- `act=lyric` → `lyric`（LRC 纯文本）
- `act=share` → `url` `passcode` `expiresAt`

---

## 上游接口与实测要点

| 事项 | 结论 |
|------|------|
| 请求方法 | **必须 POST**。GET 一律 `{"code":-1,"msg":"搜索关键词不能为空"}` |
| 平台拆分 | `myhkw:kw` / `myhkw:wy` 仅在 `act=search` 拆成 `platform=myhkw` + `type=kw\|wy`，后续接口直接 `platform=myhkw` |
| 签名 | `sign` + `time` 由上游在搜索结果里下发，本模块**只透传不计算**；不带则 `{"code":-3,"msg":"请求已过期"}`（实为缺参数，旧签名实测仍可用） |
| A/B 的 songid | 必须用 `media_id`，传纯 `id` 报 `{"code":-2,"msg":"参数校验失败"}` |
| 压缩 | 响应带 `Content-Encoding: gzip`，需 `CURLOPT_ENCODING=''` 自动解压 |
| 跨域 | 上游不返回 CORS 头，浏览器无法直连，必须经本代理 |
| 直链 | 指向酷我 / 网易云 CDN，**无需 Referer**，支持 Range，可直接 `<audio>` 播放 |
| 条数 | 上游返回条数**不固定**，通常少于请求的 `size`；`size=1` 返回空列表 |
| 偶发串歌 | K 平台请求 flac/2000 时上游偶发返回另一首 12 秒 mp3（`songid` 不符）。前端做 `songid` + `duration` 一致性校验，异常档位标注并排除 |

---

## index.html — 前端页面

卡片式布局 + 顶部统一导航栏，原生 JS（无 layui / jQuery 依赖）。

- 平台下拉（A / B / K / 夸克，默认 A）+ 关键词搜索；上游偶发返回空列表时自动重试一次
- 结果列表：封面、歌名、歌手、专辑、时长、音质标签（夸克显示「夸克网盘」），点击任一条解析；**A/B/夸克上游不返回时长，`duration=0` 时列表与详情都不显示时长**（与原平台一致，不出现 `0:00`）
- 解析结果：
  - A/B/K → 在线播放器（preload=metadata）+ 一致性校验后的各档位下载按钮 + LRC 歌词全文
  - 夸克 → 网盘分享链接 + 提取码（无歌词）
- **歌词区右上角「保存 LRC」**：把 LRC 原文存成 `.lrc` 文件
  - 文件名 `歌名 - 歌手.lrc`，非法字符（`\ / : * ? " < > |`）替换为 `_`
  - 内容带 UTF-8 BOM（`EF BB BF`），Excel / 记事本打开中文不乱码
  - 前端用 `Blob` + `URL.createObjectURL` 生成下载，不经过服务端

---

## 已实测（关键词：杨花落尽子规啼）

| 平台 | 搜索 | 后续接口 |
|------|------|----------|
| A `myhkw:kw` | 20 条，`media_id=myhkw:kw:155391604`，首条叶里 | `getUrl` → `kw-bj.kuwo.cn/...mp3`；该首无歌词 |
| B `myhkw:wy` | 20 条，`media_id=myhkw:wy:1375935067`，首条祝青/黄诗扶 | `getUrl` → `m7.music.126.net/...mp3`；`getLyric` → 1132 字节 LRC |
| K `kuwo` | 20 条 / `total=200`，首条叶里 | `getUrl` 三档；`getLyric` → 1066 字节 LRC |
| 夸克 `quark` | 3 条，首条纤灵儿er | `getShare` → `https://pan.quark.cn/s/11602a10eff2`，无需提取码 |

其它验证：

- 旧平台 `keyword=芒种` → K 平台 `total=3574`，flac 直链 `fLaC` 文件头正确、`bytes=0-31` 返回 206，`act=lyric` 返回 1367 字节 LRC
- 直链完整性：mp3 直链 `Content-Range: bytes 0-262143/3333926`（3.18 MB），`ffprobe` 读出 `duration=208.33s`
- 保存 LRC：文件名 `芒种 - 音阙诗听&赵方婧.lrc`，2180 字节 / 80 行，首字节 `EF BB BF`
- 380px 移动端无横向溢出

---

## 依赖

- **PHP 8.0+**（`curl` 扩展）
- 上游平台在线即可，无需第三方库

## 注意事项

本工具仅供学习与技术研究使用。作品版权归属原作者，请勿用于商业用途或超出个人学习范围。
