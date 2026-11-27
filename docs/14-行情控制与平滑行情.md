# 2026-11-24 行情控制（全产品下拉）+ 平滑行情 说明

> 后台：https://m.vexus.us.com/admin/login/login（admin/123456）
> 本次改动已上线

## 一、新增「行情控制」页（下拉选择全部产品）

**后台 → 订单管理 → 行情控制**（菜单里新增）

- 下拉框包含全部 **43 个产品**：EURUSD、GBPUSD、AUDUSD、USDHKD、USDJPY、BTC/USDT、ETH/USDT、現貨黃金、白銀、國際原油、LTC、DOGE、XRP、SOL…（外汇 / 加密 / 贵金属 / 期货类都在）
- 页面功能：
  1. **立即拉盘**：输入点位（正=涨、负=跌），一次性调整该产品价格；
  2. **行情剧本 · 渐变拉盘**：输入目标价 + 时长（5~20 分钟），价格会在时长内平滑走到目标价，**到价自动停止**，并把基准价重置为目标价（不会回撤）；
  3. 页面实时显示当前价格与渐变进度（剩余时间）。

> 原来的「单控」按钮（订单列表每行）继续保留：用于按**单个订单**设止盈止损 / 拉盘。

## 二、行情显示：从“跳一下再停”改为连续平滑

- 行情驱动改为：**每 1 秒一次轻量 tick**（只更新价格），**完整行情（K线落库/结算）改为后台异步执行**，不再阻塞轻量 tick；
- 每 tick 价格波动约 ±0.035%，并带软性均值回归；
- 实测 ETH 价格 1.2 秒采样：2204.67 → 2204.01 → 2202.85 → 2202.71 → 2201.66…… 连续变化。

## 三、模拟行情模式

- 配置管理新增参数：
  - `quote_mode` = `sim`（模拟行情，不拉真实大盘；改 `real` 恢复真实行情）；
  - `demo_mode` = `1`（前台显示“模拟交易环境 · 行情与资金均为模拟，仅供教学演示”横幅）。
- 已把产品基准价重置为当前价，避免历史价格造成跳变。

## 四、截图

- `截图/01_行情控制页.png`
- `截图/02_行情控制页_选择EURUSD.png`

## 五、回滚

改动文件已备份 `*.bak.20261124c`：
```
application/index/controller/Getdata.php
application/index/controller/Index.php
application/admin/controller/Order.php
application/admin/view/head.html
application/admin/view/order/control.html
application/admin/view/menu.html
application/admin/view/order/market.html (新增)
/www/docker/weijiaoyi/quote-worker.php
```
回滚后 `rm -rf runtime/temp/* runtime/cache/*` 并 `docker restart wpj-quote`。
