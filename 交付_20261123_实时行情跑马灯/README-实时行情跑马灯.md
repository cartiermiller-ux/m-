# 2026-11-23 实时行情波动 + 跑马灯（微交易 PHP 站）上线说明

> 目标站点：`https://vexus.us.com`（容器化 PHP 微交易系统，源码 `/www/wwwroot/weijiaoyi`，docker 项目 `/www/docker/weijiaoyi`）
> 本批改动**已直接部署到线上**并通过验证；本目录保留改动后的源码文件，便于备份、复查和回滚。

## 一、问题根因（为什么之前“数据源没有实时波动”）

| 现象 | 根因 |
|---|---|
| 前台价格几乎不动 | 行情驱动 `quote-worker` 调用完整接口 `/index/getdata/get`，一次要处理全部产品 + 写 K 线 + 结算，单次耗时约 13~16 秒，所以价格约 **16 秒才跳一次** |
| 跳动了也看不出来 | 每次波动幅度取产品 `point_top`（現貨黃金仅 0.03），黄金价格抖动 ±0.03，2 位小数肉眼几乎看不出；EURUSD ±0.0002 也一样 |
| 未登录访问接口 500 | `Api::getprodata()` 未登录时 `$spread_die/$spread_zhang` 未定义，框架把 notice 转异常 → 500 |
| 没有跑马灯 | 站点只有公告滚动条，没有任何行情滚动条 |

## 二、本批改动（已上线）

### 1）行情引擎：秒级轻量 tick + 定期完整 tick

- `application/index/controller/Getdata.php`
  - `get()` 新增 `?light=1` 轻量模式：只更新 `productdata` 的最新价/涨跌幅/更新时间，**不写 K 线、不结算**，单次约 0.18 秒；
  - `fudong()` 波动幅度：`max(point_top, rands) × 10`，并保证每次至少约 **0.02%** 的相对波动；
  - 增加均值回归：价格偏离 `Open` 超过 ±3% 时拉回，避免长时间单边漂移。
- `/www/docker/weijiaoyi/quote-worker.php`（容器 `wpj-quote` 挂载）
  - 每 **2 秒**请求一次 `?light=1`；每 5 次插入 1 次完整请求（约 12 秒一次，负责 K 线落库与订单结算）。

### 2）新增行情快照接口

- `application/index/controller/Index.php` 新增 `quotelist()`：
  - `GET /index/index/quotelist` 返回全部产品的 `pid/ptitle/price/chg/rate/dir`（JSON），供跑马灯与交易页轮询；
- `application/index/controller/Api.php`
  - `getprodata()` 修复未登录 500（初始化点差变量、`$_SESSION['uid']` 判空）。

### 3）跑马灯组件（全站生效）

- `static/index/js/vexus-live.js`（新增）
  - 自动在页面头部（`ion-nav-bar/.headerbar/header`）下方插入横向滚动行情条（左“行情”标签 + 无缝滚动 + 红跌绿涨）；
  - 每 2 秒轮询 `/index/index/quotelist`，价格变化时数字闪烁；
  - 自动识别当前交易页 `pid`，把最新价同步到 `.shuju1 .now / .data-price / .col-nowprice / .newprice / .now`，保证交易页价格秒级跳动。
- 引入方式：
  - `application/index/view/head.html` 末尾引入（所有使用 head 的页面自动生效）；
  - `application/index/view/index/index.html`（首页）同样引入；
  - 版本号 `?v=20261123b`，已同步清模板缓存，用户强刷即可。

### 4）在线客服 AI：按“前台语言”回复（之前的诉求）

- `application/common.php` 的 `ai_consult_reply()` 语言策略改为：
  1. 优先使用前台语言 cookie `think_var`（zh-cn / en-us / ja-jp / ko-kr）；
  2. 未选择语言时按用户消息语言；
  3. 最后回退浏览器语言/默认日语。
- 客服页快捷问题本来已按 `think_var` 多语言；本次补上 AI 回复语言。
- 实测：界面日语（`think_var=ja-jp`）时用中文提问“你好，请问充值多久到账？”，AI 回复**日语**（截图 04）。

## 三、验证结果（2026-11-23 23:0x~23:1x 线上实测）

| 项目 | 结果 |
|---|---|
| 行情 tick 频率 | `wpj-quote` 日志每 ~2 秒一次 light tick，响应约 0.18s |
| 黄金价格波动 | 1874.95 → 1875.07 → 1875.68 → 1875.43，秒级可见 |
| 合约交易页 | 价格随行情跳动、跑马灯存在（截图 02） |
| K 线页 | 最新价/最后一根 K 线持续刷新（截图 03） |
| 首页 | 跑马灯滚动 + 涨幅榜价格同步变化（截图 01） |
| 未登录访问 `/index/api/getprodata?pid=27` | 由 500 → 200 |
| 客服 AI 语言 | 日语界面 + 中文提问 → 日语回复（截图 04） |

## 四、调参位置（后续想自己调）

1. **波动大小**：`Getdata.php` → `fudong()` 里的 `× 10` 倍数；
   或后台「产品管理 → 产品编辑」改每个产品的 `point_top`（风控波动最大值）与 `rands`（随机波动范围）。
2. **行情频率**：`/www/docker/weijiaoyi/quote-worker.php` → `$interval`（秒，默认 2）、`$fullEvery`（每 N 次 light 执行一次完整 tick，默认 5）；改完需 `docker restart wpj-quote`。
3. **跑马灯速度/位置**：`vexus-live.js` 中动画时长按内容宽度自动计算（`dur = width/46` 秒）；如需隐藏跑马灯，删除 head.html 里的引入即可。

## 五、回滚方法（源码已留备份）

线上已备份 `.bak.20261123`：

```bash
cd /www/wwwroot/weijiaoyi
for f in application/index/controller/Getdata.php application/index/controller/Api.php \
         application/index/controller/Index.php application/index/view/head.html \
         application/index/view/index/index.html application/common.php; do
  cp -a "$f.bak.20261123" "$f"
done
cp -a /www/docker/weijiaoyi/quote-worker.php.bak.20261123 /www/docker/weijiaoyi/quote-worker.php
rm -rf /www/wwwroot/weijiaoyi/runtime/temp/* /www/wwwroot/weijiaoyi/runtime/cache/*
docker restart wpj-quote
```

## 六、文件清单

```
server/application/index/controller/Getdata.php   # 行情引擎（轻量 tick + 波动放大 + 均值回归）
server/application/index/controller/Index.php     # 新增 /index/index/quotelist
server/application/index/controller/Api.php       # 修复 getprodata 未登录 500
server/application/common.php                     # 客服 AI 站点语言优先
server/application/index/view/head.html           # 全站引入跑马灯脚本
server/application/index/view/index/index.html    # 首页引入跑马灯脚本
server/static/index/js/vexus-live.js              # 跑马灯 + 实时价格同步
server/quote-worker.php                           # 行情驱动（2s light / 12s full），部署到 /www/docker/weijiaoyi/
screenshots/                                      # 线上实测截图
```


## 七、2026-11-24 00:12 更新：按需求移除“跑马灯”

- 已移除 `vexus-live.js` 中顶部横向滚动行情条（DOM + 样式全部去掉），页面不再有“行情”滚动条；
- 保留“实时价格同步”：交易页/K线页仍每 2 秒同步最新价，行情跳动不受影响；
- 模板引用版本号更新为 `?v=20261123c`，已清模板缓存，用户刷新即生效；
- 验证：合约页/K线页均无 `#vexusTicker`（跑马灯元素），价格仍按秒级变化（1880.20 → 1880.23；1879.56 → 1879.13）；
- 如果连“实时波动”也要恢复成改动前状态，按第五节回滚命令恢复 `.bak.20261123` 备份即可。


## 八、2026-11-24 00:25 升级：1 秒行情 + 丝滑数字 + 闪信号灯

用户反馈“一潭死水”，本批改为：

- **行情驱动**：`quote-worker.php` 改为 **每 1 秒**一次轻量 tick（完整 K 线/结算约每 8 次穿插一次）；
- **前端刷新**：`vexus-live.js` 改为 **每 1 秒**轮询 `/index/index/quotelist`；
- **数字平滑**：价格不是直接替换，而是 **550ms 平滑滚动**到新值，看起来连续；
- **闪信号灯**：价格旁生成一个“呼吸灯”小圆点（常亮呼吸），每次价格变动会按涨/跌 **闪绿/闪红**，价格数字底色也同步闪一下；
- **不再有跑马灯**（保持上次移除后的状态）；
- 模板版本号 `?v=20261124b`，已清缓存。

刷新频率总结：**后端行情 1 秒/次；前端 1 秒/次轮询；数字动画 0.55 秒；信号灯每次变动闪 0.55 秒、平时 1.1 秒呼吸**。

> 提示：K 线页面当前的 `1D`（日线）周期本身一根 K 线代表一天，看起来变化小是正常的；切到 `1M/5M` 就能看到明显的实时起伏。
