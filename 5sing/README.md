# 5sing 模块

5sing（酷狗原创音乐）歌曲直链解析，返回**整首**多音质直链。

---

## 文件说明

### 5sing.php — 解析器（核心）

```
http://music.local/5sing/5sing.php?id=1643163&t=yc
http://music.local/5sing/5sing.php?url=https://5sing.kugou.com/yc/1643163.html
```

**参数**

| 参数 | 说明 |
|------|------|
| `id` | 歌曲 id，配合 `t` 指定类型 |
| `t` | 歌曲类型：`yc` 原创（默认）/ `fc` 翻唱 / `bz` 伴奏 |
| `url` | 歌曲页地址，自动解析出 id 与类型 |
| `format` | `json`（默认）或 `html`（可点击的链接列表） |

**接口**

| 用途 | 地址 | 签名 |
|------|------|------|
| 主接口 | `https://5sservice.kugou.com/song/getsongurl` | 需要 |
| 备用接口 | `http://mobileapi.5sing.kugou.com/song/getSongUrl` | 免签名 |

> 备用接口**必须走 HTTP**，用 HTTPS 请求会返回空。

**签名算法**

```
signature = md5( SECRET + 按 key 字典序拼接的 "key=value" + SECRET )
SECRET    = 5uytoxQewcvIc1gn1PlNF0T2jbbOzRl5
```

签名参数需包含歌名与歌手，因此必须先拿到歌曲信息再请求直链。

**输出**

`data.links` 为音质数组，每项含 `level`（sq/hq/lq）、`label`、`url`、`backup`（备用直链）、`size`、`sizeText`、`ext`。

`data.source` 标明本次走的是 `signed`（主接口）还是 `mobile`（备用接口）。

---

## index.html — 前端页面

现代卡片式布局，原生 JS（无 layui / jQuery 依赖），通过 `fetch` 调 JSON 接口，结果以 iframe 承载 HTML 输出。

---

## 已实测可用的 id

`1643163`（望月台 - 清莞）、`1804268`、`403341` —— 主接口均能返回直链，MP3 直链 HEAD 返回 `200 audio/mpeg`。

---

## 依赖

- **PHP 8.0+**（`curl` 扩展）
- 无需任何第三方库

## 注意事项

本工具仅供学习与技术研究使用。作品版权归属原作者，请勿用于商业用途或超出个人学习范围。
