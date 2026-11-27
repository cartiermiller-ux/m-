# 前端补丁变更记录（PC + WAP）

> 生成时间：2026-11-14 03:52（Asia/Shanghai）
> 生成脚本：`deploy/frontend/patch-frontend.ps1 -Domain your-domain.com`（Linux 用同目录 `patch-frontend.sh`）
> 原始目录（只读）：`Vexus虚拟货币交易所源码 Java多语言交易所现货合约闪兑\前端wap+pc编译后\zcx`
> 输出目录：`deploy/frontend/zcx`（640 个文件 / 36.74 MB，可直接上传到服务器 `/www/wwwroot/vexus/site`）
> 原始目录：844 个文件 / 41.00 MB（未被修改）

> ⚠️ 当前产物是按**占位域名 `your-domain.com`** 生成的。正式发布前必须用真实域名重新跑一遍脚本，例如
> `pwsh -File patch-frontend.ps1 -Domain vexus.io`（Linux：`bash patch-frontend.sh -d vexus.io`），
> 否则前端 WebSocket/注册跳转会指向不存在的占位域名。

---

## 1. 统计总览

| 项目 | 数值 |
| --- | --- |
| 原始文件数 / 大小 | 844 个 / 41.00 MB |
| 输出文件数 / 大小 | 640 个 / 36.74 MB |
| 域名替换 | **5 处 / 3 个文件**（`vexus.kelubit.id` 子域 1、`wss://` 2、`https://` 2，裸域名兜底 0） |
| 删除文件 | **204 个**（`wap/api` 快照 200 个、`block.js` 2 个、APP 包 2 个；另 app.html 内下载链接已摘除） |
| 注入清理 | index.html / wap/index.html 各删除 35 行；标题统一为 `Vexus` |
| 后门清理 | 4 处（第三方下载域名、指纹回传后门、PWA 名称广告、来源注释） |
| 残留自检 | `kelubit`=0、`anedhaude`=0、`uchajq0`=0、广告/注入 html=0、`wap/api` 目录不存在 |

机器可读报告：`deploy/frontend/patch-report.json`。

---

## 2. 域名替换（硬编码卖家域名 → 新域名）

替换规则（脚本按顺序执行，覆盖所有文本类文件，不限于个别文件）：

| 原字符串 | 替换为 | 次数 |
| --- | --- | --- |
| `https://vexus.kelubit.id` | `https://<新域名>` | 1 |
| `wss://kelubit.id` | `wss://<新域名>` | 2 |
| `https://kelubit.id` | `https://<新域名>` | 2 |
| 其它 `*.kelubit.id` 兜底 | `<新域名>` | 0 |

被改写的文件：

| 文件 | 处数 | 说明 |
| --- | --- | --- |
| `js/app.71218f6a.js` | 3 | PC 入口：2 处 `https://kelubit.id/wap/#/login`、`#/register` 跳转 + 1 处 `wss://kelubit.id/data/websocket`（行情/ K 线 WS） |
| `js/chunk-91e00e56.ea6ad434.js` | 1 | PC 注册页 `https://vexus.kelubit.id/wap/#/register`（**卖家子域**，已整体换成新域名，不会变成 `vexus.新域名`） |
| `wap/js/app.b1f9f5578f88f56a.js` | 1 | WAP 入口 `wss://kelubit.id/data/websocket`（WAP 行情/交易 WS） |

> 说明：前端接口均为相对路径 `/api/xxx!yyy.action`，无需改域名；WAP 的 WS 地址由 WAP app 入口统一提供
> （`Home.*.js`、`perpetualContract.*.js` 均引用该入口变量），因此只改 3 个文件即可覆盖 PC/WAP。
> 脚本额外做了**断言**：替换后全量扫描 `kelubit` 必须 0 命中，且所有 `wss://` 必须属于新域名；
> 任一不满足会直接报错中止，不会产出带残留的部署包。

---

## 3. PC/WAP index.html 注入清理

两个入口页面均删除了以下卖家植入内容（各 35 行）：

| 注入项 | 处理 |
| --- | --- |
| 标题 `365ym源码网 365ym.com` | 改为 `<title>Vexus</title>` |
| `https://www.365ym.com` WhatsApp 悬浮按钮（`<a>` + `<img class="wabutton">` + `.wabutton` 样式） | 整段删除 |
| `cdnjs.cloudflare.com/.../page-accelerator.min.js` 第三方脚本 | 删除整行 |
| base64 编码的伪 SEO `keywords/description` 注入脚本（解码为“淘客源码网 wukongyw.com ... TG:@wukungymw”） | 整段删除 |
| `/block.js`（PC 根目录引入；WAP 里为注释） | 删除引用行，并删除 `block.js` / `wap/block.js` 文件 |

清理后 PC `index.html` 为 227 行、WAP `wap/index.html` 为 25 行，只保留正常入口脚本/样式。

---

## 4. 删除文件清单（204 个）

| 路径 | 数量 | 原因 |
| --- | --- | --- |
| `wap/api/**` | **200 个 / 1.45 MB** | 卖家保存的接口响应快照（`assets!getAll.action`、`news!list.action` 等，实为 JSON 假数据）。位于 WAP 静态根下，原样部署时 nginx 会把 `/wap/api/xxx.action` 当静态文件返回；后台 JSP 里 `<base> + "wap/api/realtime!execute.action"` 会读到过期数据。**部署包中已整体排除**，nginx 另加 `location ^~ /wap/api/` 兜底反代 |
| `block.js` | 1 | F12 防调试脚本（注释里带 365ym 广告） |
| `wap/block.js` | 1 | 同上（WAP 版） |
| `Vexus.apk` | 1 | 卖家放置的未签名安装包（2.65 MB），来路不明、无法校验签名，安装会要求“未知来源”，存在后门/木马风险，**默认不发布** |
| `Vexus.mobileconfig` | 1 | iOS 描述文件（159.9 KB），会要求安装第三方配置/信任证书，存在证书滥用与设备管理权限风险，**默认不发布** |

> 若确需发布 App，请用**自己签名、自己构建**的安装包替换，并用 `-KeepAppPackages`（Windows）/ `--keep-app-packages`（Linux）
> 重新生成后手工放回；不要发布原包。删除后 `app.html` 的下载按钮已同步摘除并把下载容器隐藏，避免死链。

---

## 5. 额外发现的卖家后门/外链（已清理，4 处）

| 文件 | 原内容 | 处理 |
| --- | --- | --- |
| `js/chunk-66efdf58.8c9b61d3.js`（PC `/app` 下载页） | `downIOS(){window.open("https://down.uchajq0.com/Vrex.app")}`：iOS 下载按钮指向**卖家第三方分发域名**；`downAndroid` 指向不存在的 `android.apk` | 两者均改为跳转 `/wap/`（网页版） |
| `wap/js/app.b1f9f5578f88f56a.js`（WAP 入口） | `getConditionUrl()`：当 `verifyLink()` 失败时，把机器码/用户名加密后**回传 `https://www.anedhaude.xyz/...`**，并接受远端下发的 `nextVersion` 与新接口地址（远程控制/指纹回传后门，P0） | 整段清空方法体（保留空方法，`node --check` 通过） |
| `wap/desk/manifest.json` | PWA 名称被改为 `Vexus - 优选源码网 yxymk.com` | 改为 `Vexus` |
| `app.html` 首行 | `<!-- saved from url=... https://www.asiaex-pro.com/web/down/hb -->` 来源注释 | 删除 |

清理后复验：`anedhaude`、`uchajq0`、`asiaex-pro`、`hfjdshkd`、`cdhvjfgbs` 均 0 命中。

---

## 6. 保留但需注意的内容（非卖家后门，属模板/第三方资源）

| 位置 | 内容 | 说明 |
| --- | --- | --- |
| `js/app.71218f6a.js` 多语言文案 | 服务条款/隐私政策里提到 `www.angelexs.com`、`www.demo.com`（模板前身品牌 Angel Exchange） | 纯静态法律文案，不含代码执行；建议上线前按“Vexus”品牌重写条款文案 |
| 部分 js 文案 | 邀请链接占位 `www.xxx.com`、`www.demo.com` | 占位符，实际邀请链接由接口返回 |
| CSS | `bin.bnbstatic.com`、`static.okx.com`、`file.hbfile.net`、`at.alicdn.com` 等外部图片/字体 | 第三方 CDN 资源，可正常加载；若目标网络无法访问这些域名，页面个别图标/背景会缺失，可后续下载自托管 |
| `favicon.ico`、`wap/favicon.ico` | 二进制内含 `slx.id` 字样 | 图片内嵌元数据，不影响安全；如需彻底更换请替换为自己品牌的 favicon |
| `.well-known/acme-challenge/...` | 旧域名 ACME 验证残留文件 | 保留无害，签发新证书时会被覆盖 |
| `Vexus.mobileconfig` | 已删除 | 如保留（`-KeepAppPackages`）脚本会同步把其中 `vexus.kelubit.id` 换成新域名 |

---

## 7. 与原始目录对比

| 对比项 | 原始 zcx | 补丁后 deploy/frontend/zcx |
| --- | --- | --- |
| 文件数 | 844 | 640（-204） |
| 体积 | 41.00 MB | 36.74 MB（-4.26 MB） |
| 注入广告 / 防调试脚本 | 有 | 无 |
| 卖家域名 `kelubit.id` | 5 处 | 0 处（改为 `your-domain.com` 占位） |
| 卖家后门回传 | 1 处 | 0 处 |
| `wap/api` 假数据 | 200 个文件 | 已排除 |
| 标题 | `365ym源码网 365ym.com` | `Vexus` |
| 原始目录本身 | 未被修改（脚本只读） | — |

---

## 8. 0 命中复验命令（发布前必须执行）

在仓库根目录（含 `deploy/frontend/zcx` 的目录）执行，**期望无输出 / 输出 0**：

```bash
# ① 卖家域名 + 后门域名必须 0 命中（无输出）
grep -rIl -E 'kelubit|anedhaude|hfjdshkd|cdhvjfgbs' deploy/frontend/zcx

# ② kelubit 出现次数必须为 0
grep -RIs -o kelubit deploy/frontend/zcx | wc -l

# ③ 除新域名外的 WebSocket 地址必须无输出（重点看 WAP 的 wss）
grep -RIn 'wss://' deploy/frontend/zcx/js deploy/frontend/zcx/wap/js | grep -v your-domain

# ④ 广告/注入/防调试脚本必须无输出
grep -rIl -E '365ym\.com|cdnjs\.cloudflare\.com|/block\.js' deploy/frontend/zcx

# ⑤ 假数据目录与 APP 包必须不存在
test -d deploy/frontend/zcx/wap/api && echo 'wap/api 仍存在!' || echo 'OK: wap/api 已排除'
ls deploy/frontend/zcx/Vexus.apk deploy/frontend/zcx/Vexus.mobileconfig 2>/dev/null || echo 'OK: APK/描述文件未发布'
```

本次实际执行结果（Windows，Git Bash）：

```
① exit=1（无输出，符合预期）
② 0
③ exit=1（无输出，符合预期）
④ exit=1（无输出，符合预期）
⑤ OK: wap/api 已排除；OK: APK/描述文件未发布

wss 实际内容：
deploy/frontend/zcx/js/app.71218f6a.js:1:wss://your-domain.com/data/websocket
deploy/frontend/zcx/wap/js/app.b1f9f5578f88f56a.js:1:wss://your-domain.com/data/websocket
```

> 注意：上面 `grep -v your-domain` 是占位域名版本的命令；用真实域名重新生成后，请把 `your-domain` 换成真实域名再执行，
> 或直接执行 ③ 的命令查看是否有输出（有输出即需人工确认）。

---

## 9. 路由模式结论（写 Nginx try_files 的依据）

- 在 PC/WAP 的 `app.*.js` 与 `chunk-vendors.*.js` 中均**没有** `mode:"history"` / `mode:"hash"` 的 router 配置：
  PC 的 router 是 `new VueRouter({routes:[...]})`，WAP 是 `new VueRouter({scrollBehavior:..., routes:[...]})`，
  vue-router 未传 `mode` 时默认 **hash 模式**，即 PC 地址形如 `https://域名/#/index`、WAP 形如 `https://域名/wap/#/login`。
- 因此 Nginx 用兼容写法即可：`try_files $uri $uri/ /index.html;`（PC）与 `try_files $uri $uri/ /wap/index.html;`（WAP），
  对 hash 模式无副作用；若以后改成 history 模式，这两条 fallback 正好是必需的。
- 最终确认方法：打开页面看地址栏是否带 `#`；或在 js 里搜索 `createWebHistory`（不存在=不是 history 模式）。

---

## 10. 重新生成 / 更新本记录

```powershell
# Windows（PowerShell 5.1 或 pwsh 7）
cd deploy\frontend
powershell -ExecutionPolicy Bypass -File .\patch-frontend.ps1 -Domain 你的域名
```

```bash
# Linux（源码上传到服务器后直接跑，或本地 WSL/Git Bash）
cd deploy/frontend
chmod +x patch-frontend.sh
bash patch-frontend.sh -d 你的域名
```

两个脚本功能等价（Linux 版输出与 Windows 版逐字节一致，仅文件末尾换行可能差 1 字节），都会：
清空旧副本 → 重新复制 → 清理注入/后门 → 排除 `wap/api` → 域名替换 → 0 命中断言 → 写 `patch-report.json`。

## 11. 相关文件

| 文件 | 说明 |
| --- | --- |
| `deploy/frontend/patch-frontend.ps1` | Windows 补丁脚本（默认域名 `your-domain.com`） |
| `deploy/frontend/patch-frontend.sh` | Linux 补丁脚本（参数 `-d 域名`） |
| `deploy/frontend/patch-report.json` | 最近一次运行的机器可读统计与断言结果 |
| `deploy/frontend/zcx/` | 生成的静态站点（上传到 `/www/wwwroot/vexus/site`） |
| `deploy/nginx/vexus-single-domain.conf` | 单域名 Nginx 主配置（含 `/api/`→`/web/api/`、`/data/` WS 等） |
| `docs/04-前端与Nginx.md` | 部署、验证、排错完整文档 |
