# 2026-11-22 交付：合约方向按钮选中态修复 + 外汇模拟交易完整操作流程

## 一、本次改了什么

| # | 文件 | 说明 |
|---|---|---|
| 1 | `site/css/vexus-trade-theme.css` | **修复交易页「做多买入 / 做空买入」选不了方向/没有高亮**：原来主题把两个按钮都强制刷成固定渐变色，组件切换选中类（`deliveryTypeActive` / `deliveryTypeActiveRed`）被覆盖 → 看起来两个都"亮着"、点了没反应。改为：默认灰色未选中，选中项绿/红渐变 + 描边发光 + ✓，鼠标指针变手型。 |
| 2 | `site/index.html` | 只改 1 处：`vexus-trade-theme.css?v=20261120` → `?v=20261122`（该 CSS 线上缓存 30 天且 immutable，必须换版本号才会加载新样式）。 |
| 3 | `site/tradfi/forex/index.html` | 外汇模拟交易页：补全**完整操作流程**（见 `docs/09-外汇模拟交易操作流程.md`）：① 拉盘/浮点比例修复（`0.0066` 现在正确等于 **+0.66%**，原来被多除 100 只有 0.0066%）；② 拉盘结束后保持不再回落；③ 持仓浮动盈亏/止盈止损判断纳入拉盘价格；④ **止盈/止损自动触发平仓**（弹提示 + 写平仓记录 + 返还保证金和盈亏）；⑤ 持仓表下方新增「平仓记录」；⑥ 行情头部新增拉盘进度徽标；⑦ 手动平仓也写入平仓记录。 |
| 4 | `docs/09-外汇模拟交易操作流程.md` | 前台操作流程、拉盘规则、后台 JSON 配置字段、验收复测清单。 |
| 5 | `截图/` | 修复前后 & 完整流程截图。 |

## 二、上传部署（宝塔面板「文件」）

> 目标目录：`/www/wwwroot/vexus/site/`（即站点根目录）
> 建议先备份同路径旧文件（宝塔右键「复制」即可）。

1. 上传覆盖：
   - `site/index.html` → `/www/wwwroot/vexus/site/index.html`
   - `site/css/vexus-trade-theme.css` → `/www/wwwroot/vexus/site/css/vexus-trade-theme.css`
   - `site/tradfi/forex/index.html` → `/www/wwwroot/vexus/site/tradfi/forex/index.html`
2. 无需重启 Nginx/Tomcat，无需改数据库。
3. 浏览器 **Ctrl+F5 强刷**（WAP/APP 端清缓存或重进页面）。

> 如果不想整份替换 `index.html`：也可以只在服务器上把该文件中 `vexus-trade-theme.css?v=20261120` 一处改成 `vexus-trade-theme.css?v=20261122`，效果相同。

## 三、验证方法

1. **方向按钮**：打开 `https://vexus.us.com/#/trade/btc?RouterName=delivery`
   → 右侧面板「做多买入 / 做空买入」：当前方向高亮（绿/红 + ✓），点另一个立即切换高亮。
2. **外汇流程**：打开 `https://vexus.us.com/tradfi/forex/`
   → 选 100x、数量 10、打开止盈填 `1.125` → 买入
   → 看右上徽标 `拉盘 +0.xx% · 剩余 Ns`，持仓浮动盈亏随拉盘上涨
   → 价格触及 1.125 自动平仓，弹 `止盈触发 · EUR/USD 已平仓 +X.XX USD`，平仓记录多一笔，余额增加。
3. 配置路径：`/www/wwwroot/vexus/site/forex-paper-config.json`（本次**未改动**，线上原配置 `ramp_up_percent: 0.0066` 在新代码下即为 +0.66%）。

## 四、注意事项

- 本次未改动后端 WAR、数据库、Nginx 配置。
- `forex-paper-config.json` 未随包上传：线上当前配置为 `ramp_up_enabled:true / ramp_up_seconds:60 / ramp_up_percent:0.0066`（另有 `default_leverage:100`、`stop_loss_enabled:true`，以后台实际为准），新代码下 `0.0066` 即 +0.66%。如需调整拉盘幅度，改这个 JSON 后前台刷新即可。
- 截图中的行情为演示用模拟报价（EUR/USD 1.11840 起，取线上 24h 区间内的价位），用于展示“拉盘→浮盈→止盈自动平仓”完整链路；线上实时报价以 `/realtime/*` 为准。
- 外汇页操作细则见 `docs/09-外汇模拟交易操作流程.md`。

## 五、本包截图

| 文件 | 说明 |
|---|---|
| `截图/00_修复前_两个方向按钮都亮着.png` | 修复前：做多/做空两个按钮都是彩色，"选中"看不出 |
| `截图/01_交易页_做多选中态.png` | 修复后：做多高亮（绿+发光+✓），做空灰色 |
| `截图/02_交易页_做空选中态.png` | 修复后：点做空 → 做空高亮（红+发光+✓），做多灰色 |
| `截图/03_外汇_下单面板_止盈1.125.png` | 外汇页：EUR/USD、100x、10 手、止盈 1.125 |
| `截图/04_外汇_持仓中_拉盘浮盈.png` | 买入后持仓，拉盘徽标 +0.41%，浮动盈亏 +3.06 USD |
| `截图/05_外汇_止盈触发自动平仓.png` | 价格触及 1.125 自动止盈：提示 + 平仓记录 +5.93 USD |
| `截图/06_外汇_初始页面.png` | 外汇模拟交易页整体（模拟资金标注清晰） |

