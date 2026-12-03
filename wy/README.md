# wy 模块

网易云音乐解析：按单曲 ID 获取歌曲信息、歌词、mp3 真实地址，支持在线播放与直链下载。

**全部功能在同一页内完成，不跳转任何子页面。**

---

## 文件说明

### index.html — 前端页面（单页）

双栏布局：左栏「歌曲信息与歌词」，右栏「播放与下载」。

用 `fetch` 调 `api.php` 的两个动作拿数据，用原生 DOM 渲染，**没有 iframe，也没有子页面跳转**。

播放器的 `src` 指向同源模拟外链 `302.php?id=<id>/<id>.mp3`，因此拖动进度条可用。

### api.php — JSON 接口

供前端 `fetch` 调用，两个动作：

| 动作 | 地址 | 返回 |
|------|------|------|
| `info` | `api.php?act=info&id=<id>` | 歌曲信息 + 歌词 |
| `url` | `api.php?act=url&id=<id>` | mp3 真实地址、是否可用、文件名 |

**数据源**

| 用途 | 接口 |
|------|------|
| 歌曲信息 | `http://music.163.com/api/song/detail/?id=<id>&ids=[<id>]` |
| 歌词 | `http://music.163.com/api/song/lyric/?id=<id>&lv=1&kv=1&tv=-1` |

**info 返回字段**：`name` / `artist` / `album` / `subType` / `img` / `publishTime` / `size` / `sr` / `bitrate` / `playTime` / `extension` / `lyric`

**url 返回字段**：`hasUrl` / `url`（源站真实地址）/ `message` / `filename` / `fakeUrl`（模拟外链）

### 302.php — 模拟外链 / 流式代理

```
http://music.local/wy/302.php?id=2164374962/2164374962.mp3
```

这是**纯流式代理**，直接输出音频字节，供 `<audio src>` 使用。接受三种等价写法：

- `?id=2164374962`
- `?id=2164374962/2164374962.mp3`（模拟网易云外链格式，前端使用这个）
- `?id=2164374962.mp3`

**为什么用模拟外链**

1. 同源地址，绕开浏览器跨域与防盗链限制；
2. 转发 `Range` 请求，播放器可拖动进度、可秒开；
3. 对外只暴露 id，不暴露源站带签名的长 URL。

**Range 支持**（实测）：

| 请求 | 响应 |
|------|------|
| 无 Range | `200`，`Content-Length: 2017965` |
| `Range: bytes=0-1023` | `206`，`Content-Range: bytes 0-1023/2017965` |
| `Range: bytes=500000-500999` | `206`，`Content-Range: bytes 500000-500999/2017965` |
| `Range: bytes=-1024`（尾部） | `206`，`Content-Range: bytes 2016941-2017964/2017965` |

### d.php — 下载代理

```
http://music.local/wy/d.php?id=2164374962&n=<文件名.mp3>
```

跟随 302 后输出二进制正文，响应头带 `Content-Disposition`（中文文件名用 RFC 5987 `filename*=UTF-8''` 编码）与真实 `Content-Length`。

---

## ⚠ 关键坑：不要跟随 302 跳转

`outer/url` 返回的 302，`Location` 指向 `m701/m801.music.126.net`。

- **让 curl 直接跟随跳转** → 火山 CDN（`Server: volc-dcdn`）返回 **403 `Not Allowed For mXXX.music.126.net`**
- **不跟随，拿到 Location 后单独请求** → **200**（`Server: openresty`，NOS 对象存储）

两者请求的是同一个 URL，差别只在跳转链。实测跟随时 8/8 次全部 403，不跟随时 200。

因此 `api.php` 与 `302.php` 都固定 `CURLOPT_FOLLOWLOCATION = false`，只取 `CURLINFO_REDIRECT_URL`。

---

## 已修复的缺陷

原实现存在以下问题，均已修正：

| 问题 | 原因 | 修正 |
|------|------|------|
| `Fatal error: count(): Argument #1 must be of type Countable\|array, stdClass given` | `json_decode()` 默认返回 `stdClass`，被传给 `count()` | 统一改用关联数组模式 `json_decode($s, true)`，并加类型校验 |
| MP3 的 `ID3` 头不在 offset 0 | HTML/PHP 警告输出混在二进制正文之前 | 输出正文前不再有任何 echo，警告全部抑制 |
| 404 页面被存成 `.mp3` | 未校验跳转结果就直接下载 | 先校验状态码与 `Content-Type`，命中 404 或非音频类型时返回 502 并给出中文提示 |
| `explode('download', $url)` 报 `Undefined array key 1` | 网易云 CDN 路径已不含 `download` 段 | 移除该逻辑，改用 curl 跟随跳转直接取正文 |
| `Content-Length` 在正文之后发送 | 响应头顺序错误 | 改为输出正文前统一 `header()` 设置 |
| 播放器控件不可见 | iframe 内联 `style='height:98%'` 覆盖 CSS 高度，内容被裁 | 改为单页内联渲染，不再用 iframe |

---

## 上游限制

网易云已限制外链直连，`outer/url` 接口对多数曲目返回 404 —— 实测抽测 5 个 ID，2 个可用、3 个 404。**这是上游限制，与本模块实现无关**。

无可用直链时，页面会给出明确的中文提示，而不是 PHP 警告。

---

## 依赖

- **PHP 8.0+**（`curl` 扩展）
- 前端零依赖（原生 JS，已移除 jQuery）

## 注意事项

本工具仅供学习与技术研究使用。歌曲版权归属原权利人，请勿用于商业用途或超出个人学习范围。
