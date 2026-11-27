# Vexus PC 站导航栏：图标库升级 + 下拉交互修复（2026-11-15）

> 适用站点：`https://vexus.us.com/`（PC 站，部署目录 `/www/wwwroot/vexus/site`）
> 本次只改 4 个前端文件，**不动后端、不需要重启**，刷新页面即生效。

## 1. 改动清单

| 文件 | 说明 |
| --- | --- |
| `js/lucide.min.js` | **新增**。Lucide 官方 UMD 构建（v1.72.0，ISC 许可），486,325 B |
| `js/vexus-nav.js` | 菜单项改为 Lucide 图标 + 下拉悬停逻辑重写 |
| `css/vexus-nav.css` | 紫色线性图标样式 + 下拉“悬停桥”+ `.vexus-open` 展开态 |
| `index.html` | 在 `vexus-nav.js` 之前引入 `lucide.min.js`，导航样式/脚本版本号改为 `v=20261115b` |

原文件备份：同目录下 `*.bak.20261115`（`js/vexus-nav.js.bak.20261115`、`css/vexus-nav.css.bak.20261115`、`index.html.bak.20261115`）。

## 2. 图标库选型

| 库 | 许可 | 图标量 | 风格 | 集成方式 | 结论 |
| --- | --- | --- | --- | --- | --- |
| **Lucide**（选用） | ISC | 1500+（本地包实测 2356 个 SVG） | 24×24 极简线性，stroke 1.75~2，圆头圆角 | 官方 `lucide` / `lucide-static` 包，自带 UMD（`<script>` 即用，无需构建） | ✅ 最贴合“紫色极简线性” |
| Tabler Icons | MIT | 5900+ | 线性，stroke 2，略方正 | `@tabler/icons`，同样有 UMD | 备选，图标更全但视觉更“硬” |
| Iconify | 聚合器（各图标集许可不同） | 20 万+（聚合） | 取决于所选图标集 | `@iconify-json/lucide` + runtime / 离线打包 | 适合混用多套，但需额外 runtime |

**推荐结论：Lucide。** 官方包可直接下载使用，不必手写图标路径：

```bash
pnpm add lucide          # 取 dist/umd/lucide.min.js → 站点 /js/lucide.min.js
# 或只取 SVG：pnpm add lucide-static   # node_modules/lucide-static/icons/*.svg
```

页面里用法（本次集成方式）：

```html
<script src="/js/lucide.min.js?v=20261115"></script>
```

```js
// 菜单项渲染成 <i data-lucide="chart-candlestick"></i>
lucide.createIcons({ attrs: { 'stroke-width': 1.75 } });
```

颜色/粗细全部由 CSS 控制（`currentColor`）：图标 `#a78bfa`，悬停 `#c4b5fd`，带 6px 紫色光晕。

## 3. 图标映射（42 个，全部来自 Lucide）

| 菜单分组 | 菜单项 → Lucide 图标 |
| --- | --- |
| 交易 · 基础 | 现货 `chart-candlestick`；打金狗 `dog`；杠杆交易 `scale`；闪兑与定投 `repeat-2`；ETF `layers`；盘前交易 `clock-3` |
| 交易 · 进阶 | Vexus Web3 `globe`；交易机器人 `bot`；跟单 `users`；跨所交易 `arrow-left-right`；OTC 银行转账 `landmark`；OTC RFQ `file-search` |
| 合约 | 合约 `chart-line`；CFD 合约 `line-chart`；事件合约 `calendar-clock`；期权 `shuffle`；统一账户 `wallet`；合约入门 `book-open`；合约活动 `gift`；模拟交易 `flask-conical` |
| TradFi | 外汇 `banknote`；全球指数 `trending-up`；大宗商品 `package`；黄金 `gem`；美股 `landmark`；市场资讯 `newspaper` |
| AI | AI 客服 `bot-message-square`；交易机器人 `bot`；跟单 `users`；分享好友 `user-plus`；合约入门 `book-open`；储备金证明 `shield-check` |
| 福利中心 | 分享好友 `user-plus`；合约活动 `gift`；股票活动 `ticket`；每日签到 `calendar-check`；任务中心 `list-checks` |
| 币圈 | 更多新闻 `newspaper`；慈善 `heart-handshake`；C2C `handshake`；行情资讯 `activity` |
| 理财 | DeFi 借贷 `coins`；投资组合 `chart-pie`；基金理财 `piggy-bank`；矿池锁仓 `pickaxe` |
| 股票 | CFD `line-chart`；美股 `landmark`；港股 `building-2`；韩股 `flag`；日股 `flag`；股票合约 `chart-candlestick`；股票活动 `ticket`；股票代币 `coins`；直通 IPO `rocket` |
| 更多 | 现货 `chart-candlestick`；闪兑 `repeat-2`；C2C `handshake`；基金理财 `piggy-bank`；矿池锁仓 `pickaxe`；推广中心 `megaphone` |

图标总览：`../截图_导航栏图标_20261115/00_图标总览.png`（也可直接打开 `00_图标总览.html` 看全部 42 个）。

## 4. 下拉交互修复（之前反馈的“鼠标还没点到选项就消失”）

**根因**：下拉面板用 `top: calc(100% + 8px/+10px)` 定位，与导航之间留了 8~10px **空隙**；鼠标从导航项往下移时会穿过空隙，此时父级 `:hover` 立即丢失，面板 `display:none`，看起来就是“还没点到就消失”。（无头 Chrome 已复现：悬停时 `display:block`，鼠标移向面板后 400ms 变 `display:none`。）

**修复（CSS 桥 + JS 宽限，双保险）**：

1. `vexus-nav.js`：给每个 `.dropdown` 绑定 `mouseenter` / `mouseleave`，悬停加 `.vexus-open`；移出后 **220ms 宽限**再关闭，进入面板（子元素）会取消关闭。
2. `vexus-nav.css`：
   - `.page-header-box .dropdown.vexus-open > .dropdown-content{display:block !important}`
   - mega 面板改为 `top:100%` + `padding-top:10px`（把空隙并进面板命中区，视觉位置不变）；
   - 「更多」面板加 `::before` 透明桥（`top:-9px;height:9px`）。

**实测结果**（无头 Chrome，1600×1000，线上页面 + 本地补丁文件替换验证）：

| 菜单 | 悬停展开 | 鼠标移入面板后 |
| --- | --- | --- |
| Transaction / Futures / Stocks / More / Earn / Community / TradFi / Rewards / AI | `display:block` | 仍为 `block`，`.vexus-open=true` |
| 中文版（合约下拉） | `display:block` | 仍为 `block` |
| 控制台错误 | 0 | — |

> 顺带修复：点菜单项后立即收起下拉（`closeMenus()`），避免跳转后面板残留在鼠标位置。

## 5. 部署（不需要重启后端）

> 已打包好 **`vexus-nav-icons-20261115.zip`**（项目根目录），解压到 `/www/wwwroot/vexus/site` 即完成（含 4 个新文件 + 3 个 `.bak.20261115` 备份）。用宝塔「文件」上传 → 解压覆盖即可，然后 Ctrl+F5。

```bash
# 方式 A：只传 4 个文件（推荐，最快）
scp deploy/frontend/zcx/js/lucide.min.js      root@服务器:/www/wwwroot/vexus/site/js/
scp deploy/frontend/zcx/js/vexus-nav.js        root@服务器:/www/wwwroot/vexus/site/js/
scp deploy/frontend/zcx/css/vexus-nav.css      root@服务器:/www/wwwroot/vexus/site/css/
scp deploy/frontend/zcx/index.html             root@服务器:/www/wwwroot/vexus/site/

# 方式 B：整站同步（注意 --delete 会删掉服务器上多出来的文件）
rsync -a --delete deploy/frontend/zcx/ /www/wwwroot/vexus/site/
```

- 上传后浏览器 **Ctrl+F5 强制刷新**即可；`index.html` 中已用 `?v=20261115b` 破缓存。
- Nginx 已开启 gzip（`gzip on; gzip_min_length 1024`），`lucide.min.js` 传输约 105 KB，且长缓存，对首屏影响很小。

> ⚠️ 不要重跑 `patch-frontend.ps1` / `.sh`：这两个脚本会从原始 `zcx` 重新生成部署目录，**会覆盖** `vexus-nav.js`、`vexus-nav.css`、`lucide.min.js`、`index.html`。若重跑了，把本目录这 4 个文件再覆盖回去即可（备份在 `*.bak.20261115`）。

## 6. 回滚

```bash
cd /www/wwwroot/vexus/site
cp js/vexus-nav.js.bak.20261115 js/vexus-nav.js
cp css/vexus-nav.css.bak.20261115 css/vexus-nav.css
cp index.html.bak.20261115 index.html
rm -f js/lucide.min.js
```

（备份文件在本次一并上传时才有；若只传了 4 个文件，回滚把旧 `vexus-nav.js/.css`、`index.html` 恢复、删除 `lucide.min.js` 即可。）

## 7. 验证截图

目录：`../截图_导航栏图标_20261115/`

| 文件 | 内容 |
| --- | --- |
| `00_图标总览.png` | 42 个 Lucide 图标总览 |
| `01_顶部导航_英文.png` / `08_顶部导航_中文.png` | 顶部导航整体 |
| `02_交易_Transaction_图标版.png` | 交易（双列）图标版 |
| `03_合约_Futures_图标版.png` / `04_股票_Stocks_图标版.png` | 合约 / 股票 |
| `05_更多_More_图标版.png` / `06_AI_图标版.png` | 更多 / AI |
| `07_顶部导航_中文_合约下拉.png` | 中文版下拉 |
| `09_旧版_文字图标_对比.png` | 旧版（文字图标）对比 |

## 8. 后续可继续优化

1. **菜单标题多语言**：目前部分 `t` 字段仍写死中文（原有逻辑），若要全语言可接 `$t`。
2. **图标替换**：Lucide 共 2356 个图标，如需换样式直接改 `vexus-nav.js` 里的 `icon:` 名称即可（全部集中在文件顶部菜单数据区）。
3. **更小体积**：若要极致优化，可用 esbuild 只打包用到的 42 个图标（当前为官方完整 UMD，486 KB → gzip ≈105 KB）。
