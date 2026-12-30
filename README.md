# musicdown

## 模块导航

站点首页：[index.html](index.html)　·　各页面顶部均有统一导航栏

| 模块 | 入口 | 说明 |
|------|------|------|
| 酷狗直链解析 | [kugou/index.html](kugou/index.html) | 歌名 / 分享链接 → 试听片段直链；MV → 各清晰度直链。详见 [kugou/README.md](kugou/README.md) |
| 5sing 直链解析 | [5sing/index.html](5sing/index.html) | 歌名 → 整首音频直链。详见 [5sing/README.md](5sing/README.md) |
| Referer 工具集 | [referer/index.html](referer/index.html) | 伪造 Referer 头绕过防盗链下载。详见 [referer/README.md](referer/README.md) |
| 网易云解析 | [wy/index.html](wy/index.html) | 单曲 ID → 歌曲信息 / 歌词 / 在线播放 / 直链下载。详见 [wy/README.md](wy/README.md) |
| Hi 无损解析 | [flac/index.html](flac/index.html) | 第三方平台 flac.music.hi.cn 代理：A / B / K / 夸克 四平台搜索、直链、歌词、网盘分享。详见 [flac/README.md](flac/README.md) |
| 抓包备忘 | [flac.music.hi.cn.html](flac.music.hi.cn.html) | 原始接口记录与直连测试表单（下方「简介」即该平台的完整抓包文档） |

## 简介
借用他人API平台进行音乐下载
origin：https://flac.music.hi.cn
请求参数模拟浏览器进行
![请求截图](jietu_header.png)
### 1.搜索音乐 请求 URL
kuwo    Kuwo歌曲解析
wyy      网易云音乐解析
https://flac.music.hi.cn/ajax.php?act=search
Request method :POST
postdata:	platform=kuwo&keyword=%E6%85%95%E5%A4%8F&page=1&size=20
response:
[{
    "code": 0,
    "msg": "ok",
    "data": {
        "list": [
            {
                "id": "73114989",
                "name": "慕夏",
                "artist": "邓寓君(等什么君)",
                "artist_id": "3190540",
                "album_name": "慕夏",
                "album_id": "10454341",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/s4s81/94/2914592866.jpg",
                "duration": "170",
                "minfo": [
                    {
                        "level": "ff",
                        "bitrate": "2000",
                        "format": "flac",
                        "size": "35.02Mb"
                    },
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "6.49Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.6Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/73114989",
                "hasHQ": true,
                "hasSQ": true,
                "time": 1794444186,
                "sign": "3c284a203480bbe94333fcb3a08d29b5"
            },
            {
                "id": "517876030",
                "name": "慕夏",
                "artist": "屿长安",
                "artist_id": "10214797",
                "album_name": "慕夏 (合唱版)",
                "album_id": "79947142",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/s4s81/4/3137474968.jpg",
                "duration": "192",
                "minfo": [
                    {
                        "level": "ff",
                        "bitrate": "2000",
                        "format": "flac",
                        "size": "21.29Mb"
                    },
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "7.36Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.94Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/517876030",
                "hasHQ": true,
                "hasSQ": true,
                "time": 1794444186,
                "sign": "03013145aa3a5d044508c88a2e2a2f0e"
            },
            {
                "id": "79116766",
                "name": "慕夏",
                "artist": "超文艺",
                "artist_id": "4110429",
                "album_name": "慕夏(DJ版)",
                "album_id": "10977358",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/s4s67/96/2809407068.jpg",
                "duration": "207",
                "minfo": [
                    {
                        "level": "ff",
                        "bitrate": "2000",
                        "format": "flac",
                        "size": "26.4Mb"
                    },
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "7.93Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "3.17Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/79116766",
                "hasHQ": true,
                "hasSQ": true,
                "time": 1794444186,
                "sign": "fc1bd3d672cef59cca6207c1ace96429"
            },
            {
                "id": "297352319",
                "name": "慕夏(DJ版",
                "artist": "声音恋人",
                "artist_id": "9990739",
                "album_name": "嗨歌合集",
                "album_id": "41300996",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/12/68/137761442.jpg",
                "duration": "294",
                "minfo": [
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "4.49Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/297352319",
                "hasHQ": false,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "99ceb8d41ecb77c840d61aa36376554f"
            },
            {
                "id": "84550081",
                "name": "慕夏",
                "artist": "伊格赛听&徐泽（要不要买菜）",
                "artist_id": "3568970",
                "album_name": "慕夏",
                "album_id": "11855047",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/90/23/2345310973.jpg",
                "duration": "167",
                "minfo": [
                    {
                        "level": "ff",
                        "bitrate": "2000",
                        "format": "flac",
                        "size": "32.61Mb"
                    },
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "6.38Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.55Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/84550081",
                "hasHQ": true,
                "hasSQ": true,
                "time": 1794444186,
                "sign": "8d53a867de72b393592aaf737e58c441"
            },
            {
                "id": "518880277",
                "name": "慕夏",
                "artist": "屿长安",
                "artist_id": "10214797",
                "album_name": "",
                "album_id": "0",
                "pic_url": "https://img1.kuwo.cn/star/starheads/120/s4s42/4/1460479484.jpg",
                "duration": "164",
                "minfo": [
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "6.29Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.51Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/518880277",
                "hasHQ": true,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "97594ef0ec80e98fabbbc6d1cc902118"
            },
            {
                "id": "83723126",
                "name": "慕夏",
                "artist": "杨硕哥哥&林泽&秦Sir",
                "artist_id": "2556359",
                "album_name": "热歌金曲",
                "album_id": "11748788",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/s4s30/6/3246365666.jpg",
                "duration": "187",
                "minfo": [
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "7.15Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.86Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/83723126",
                "hasHQ": true,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "7e7a223cecc72b591ada177b897835a7"
            },
            {
                "id": "518880173",
                "name": "慕夏",
                "artist": "屿长安",
                "artist_id": "10214797",
                "album_name": "",
                "album_id": "0",
                "pic_url": "https://img1.kuwo.cn/star/starheads/120/s4s42/4/1460479484.jpg",
                "duration": "93",
                "minfo": [
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "3.58Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "1.43Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/518880173",
                "hasHQ": true,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "76d9e306436ba9915a0cd1ceb74bea9e"
            },
            {
                "id": "140560748",
                "name": "慕夏",
                "artist": "唐莹",
                "artist_id": "1670322",
                "album_name": "慕夏",
                "album_id": "14074322",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/s4s59/59/112341816.jpg",
                "duration": "170",
                "minfo": [
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "6.49Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.6Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/140560748",
                "hasHQ": true,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "77896753d0b516e6f870ef50475ac223"
            },
            {
                "id": "289625996",
                "name": "慕夏 (cover: 邓寓君(等什么君))",
                "artist": "Jason小宋",
                "artist_id": "3407361",
                "album_name": "慕夏",
                "album_id": "40250221",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/s4s38/68/3850184824.jpg",
                "duration": "167",
                "minfo": [
                    {
                        "level": "ff",
                        "bitrate": "2000",
                        "format": "flac",
                        "size": "34.63Mb"
                    },
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "6.38Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.55Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/289625996",
                "hasHQ": true,
                "hasSQ": true,
                "time": 1794444186,
                "sign": "d1cef68e809dbe56c82deb88811740b6"
            },
            {
                "id": "235578718",
                "name": "慕夏（疗愈轻音乐）",
                "artist": "AI助眠研究所",
                "artist_id": "9706630",
                "album_name": "3D疗愈音乐 | 舒缓解压，改善睡眠",
                "album_id": "29476265",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/s4s90/56/3390186923.jpg",
                "duration": "153",
                "minfo": [
                    {
                        "level": "ff",
                        "bitrate": "2000",
                        "format": "flac",
                        "size": "12.4Mb"
                    },
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "5.84Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.34Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/235578718",
                "hasHQ": true,
                "hasSQ": true,
                "time": 1794444186,
                "sign": "c070595104a0d5289491d1e7a05b82da"
            },
            {
                "id": "73114991",
                "name": "慕夏",
                "artist": "邓寓君(等什么君)",
                "artist_id": "3190540",
                "album_name": "慕夏",
                "album_id": "10454341",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/s4s81/94/2914592866.jpg",
                "duration": "170",
                "minfo": [
                    {
                        "level": "ff",
                        "bitrate": "2000",
                        "format": "flac",
                        "size": "33.48Mb"
                    },
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "6.49Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.6Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/73114991",
                "hasHQ": true,
                "hasSQ": true,
                "time": 1794444186,
                "sign": "7bf2615539cbfcc76b89883d66737909"
            },
            {
                "id": "331653734",
                "name": "慕夏",
                "artist": "徐泽（要不要买菜）&邓寓君(等什么君)",
                "artist_id": "4182412",
                "album_name": "",
                "album_id": "0",
                "pic_url": "https://img1.kuwo.cn/star/starheads/120/s4s90/99/4087762330.jpg",
                "duration": "28",
                "minfo": [
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "1.08Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "443.05Kb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/331653734",
                "hasHQ": true,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "4d8175620363a4617368bbf962a28406"
            },
            {
                "id": "392365874",
                "name": "慕夏（DJ弹鼓版）",
                "artist": "蒋先生",
                "artist_id": "2542455",
                "album_name": "",
                "album_id": "0",
                "pic_url": "https://img1.kuwo.cn/star/starheads/120/s4s31/9/1424604973.jpg",
                "duration": "246",
                "minfo": [
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "3.76Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/392365874",
                "hasHQ": false,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "e9848b21535179c80ebe9331eaf366f4"
            },
            {
                "id": "150302088",
                "name": "慕夏",
                "artist": "风吹流年",
                "artist_id": "2557396",
                "album_name": "暴富吧闺蜜",
                "album_id": "15690249",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/s4s43/42/1086614117.jpg",
                "duration": "171",
                "minfo": [
                    {
                        "level": "ff",
                        "bitrate": "2000",
                        "format": "flac",
                        "size": "19.89Mb"
                    },
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "6.54Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.61Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/150302088",
                "hasHQ": true,
                "hasSQ": true,
                "time": 1794444186,
                "sign": "8efcfdfda29bf49662263ac378d251ac"
            },
            {
                "id": "83038538",
                "name": "慕夏",
                "artist": "白猫",
                "artist_id": "9535",
                "album_name": "",
                "album_id": "0",
                "pic_url": "https://img1.kuwo.cn/star/starheads/120/45/67/2141639748.jpg",
                "duration": "170",
                "minfo": [
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "6.49Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.6Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/83038538",
                "hasHQ": true,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "867dd5d0eab005c2dfa610c70fdc19da"
            },
            {
                "id": "216597488",
                "name": "慕夏(DJ版) - 超文艺",
                "artist": "潇四月",
                "artist_id": "9511293",
                "album_name": "热门DJ歌曲-2022",
                "album_id": "27356017",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/88/64/1759676545.jpg",
                "duration": "280",
                "minfo": [
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "4.29Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/216597488",
                "hasHQ": false,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "07c8ef91418108f59de231a3561dfb68"
            },
            {
                "id": "152640376",
                "name": "慕夏",
                "artist": "莹酱",
                "artist_id": "5320513",
                "album_name": "忘川的河",
                "album_id": "16026318",
                "pic_url": "https://img1.kuwo.cn/star/albumcover/120/s4s79/94/4124297768.jpg",
                "duration": "140",
                "minfo": [
                    {
                        "level": "ff",
                        "bitrate": "2000",
                        "format": "flac",
                        "size": "8.07Mb"
                    },
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "5.35Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.14Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/152640376",
                "hasHQ": true,
                "hasSQ": true,
                "time": 1794444186,
                "sign": "637e2195919bc3e2dc5207e763392a65"
            },
            {
                "id": "147122368",
                "name": "慕夏 (cover: 等什么君) (cover: 沐沐)",
                "artist": "王翠花儿",
                "artist_id": "7415219",
                "album_name": "",
                "album_id": "0",
                "pic_url": "https://img1.kuwo.cn/star/starheads/120/81/31/2171815314.jpg",
                "duration": "170",
                "minfo": [
                    {
                        "level": "p",
                        "bitrate": "320",
                        "format": "mp3",
                        "size": "6.49Mb"
                    },
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.6Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/147122368",
                "hasHQ": true,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "58cb4224211d6e5c806dd5e63286a694"
            },
            {
                "id": "368675830",
                "name": "慕夏(首唱会)",
                "artist": "泥鳅Niko&酷狗首唱会",
                "artist_id": "288043",
                "album_name": "",
                "album_id": "0",
                "pic_url": "https://img1.kuwo.cn/star/starheads/120/10/19/2666161676.jpg",
                "duration": "171",
                "minfo": [
                    {
                        "level": "h",
                        "bitrate": "128",
                        "format": "mp3",
                        "size": "2.61Mb"
                    }
                ],
                "link": "https://www.kuwo.cn/play_detail/368675830",
                "hasHQ": false,
                "hasSQ": false,
                "time": 1794444186,
                "sign": "2c5aa9ba2dc4ade428ae2b0d330f827c"
            }
        ],
        "total": 3589
    }
}
]

![信息截图](jietu1.png)

### 实测要点（2026-12 复测，平台仍在运行，前端已升级到 `index-mm-uc-v4.js?v=5`）

| 事项 | 结论 |
|------|------|
| 请求方法 | **必须 POST**。GET 一律返回 `{"code":-1,"msg":"搜索关键词不能为空"}`（GET 读不到请求体，与 keyword 是否为空无关） |
| 平台通道 | 上游下拉四项：**A**=`platform=myhkw&type=kw`、 **B**=`platform=myhkw&type=wy`、 **K**=`platform=kuwo`、 **夸克**=`platform=quark`；`type` 只在 `act=search` 传，后续接口 A/B 用 `platform=myhkw` |
| A/B 的 songid | 搜索结果带 `media_id`（形如 `myhkw:kw:155391604`），`getUrl` / `getLyric` 必须传它，传纯 `id` 报 `{"code":-2,"msg":"参数校验失败"}` |
| 夸克通道 | 无音频直链与歌词；点下载走 `act=getShare`（`platform=quark&songid=&time=&sign=&code=`），返回 `pan.quark.cn/s/...` 分享链接 |
| 签名 | 搜索结果每条都带 `time` + `sign`，**取直链 / 取歌词 / 取分享必须原样带回**，否则返回 `{"code":-3,"msg":"请求已过期"}`（实为缺参数） |
| 压缩 | 响应带 `Content-Encoding: gzip`，服务端中转需 `CURLOPT_ENCODING=''` 让 curl 自动解压 |
| 跨域 | 上游**不返回任何 CORS 头**，浏览器不能直连，必须经本站 PHP 代理中转 |
| 条数 | 上游返回条数**不固定**，通常少于请求的 `size`：`size=1` 返回空列表，`size=20` 实测返回过 15 与 20 条 |
| 偶发串歌 | K 平台请求 flac/2000 偶发返回另一首 12 秒 mp3（`songid` 不符），本地前端按 `songid` + `duration` 校验并排除 |

对应的本地封装见 [flac/README.md](flac/README.md)，页面入口 [flac/index.html](flac/index.html)。

### 2.以sign获取音乐下载地址请求 URL
https://flac.music.hi.cn/ajax.php?act=getUrl
Request method：POST
postdata:
MP3格式：platform=kuwo&songid=73114989&format=mp3&bitrate=320&time=1794444186&sign=3c284a203480bbe94333fcb3a08d29b5
flac格式：platform=wyy&songid=1410794851&format=flac&bitrate=874&time=1794444359&sign=9cccded2c8fda1edb62d590fd39bb848
![flac下载](jietu_down1.png)
response:
{
    "code": 0,
    "msg": "ok",
    "data": {
        "url": "https://other-bj.kuwo.cn/b72a46b55e4e8094c6ff2867f753b342/6af50bc6/ss/resource/n1/36/28/661762345.mp3",
        "format": "mp3",
        "bitrate": 320,
        "duration": 170,
        "songid": 73114989
    }
}

### 3. 下载歌词
请求 URL：https://flac.music.hi.cn/ajax.php?act=getLyric
Request method：POST
postdata:	platform=kuwo&songid=70136644&time=1796279977&sign=56218400d3b694928978b6e180d7a1bf

注意：与第 2 步一样，`time` 与 `sign` 直接取搜索结果里的值原样回传，不带则报 `请求已过期`。
response:
```json
{
    "code": 0,
    "msg": "ok",
    "data": "[ti:芒种]\n[ar:音阙诗听/赵方婧]\n[al:芒种]\n[by:]\n[offset:0]\n[00:00.00]芒种 - 音阙诗听/赵方婧\n[00:00.07]词：假寐\n..."
}
```

`data` 是 LRC 纯文本（含 `[ti:]` `[ar:]` `[al:]` 头部与逐行时间轴），不是 JSON 对象。

### 4. 直链可直接下载

第 2 步拿到的 `data.url` 指向酷我 CDN（形如 `other-er.kuwo.cn/.../F000002xFA973X2vpX.flac`），
**不需要 Referer**，实测 `fLaC` 文件头正常、支持 Range（`bytes=0-31` 返回 206），可直接下载或挂到 `<audio>` 播放。

