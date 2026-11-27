# 2026-11-22 管理后台修复：气泡红点不消失 + 外汇模拟设置页

## 一、问题 1：顶部/左侧「气泡通知（红色数字）」处理完也不消失

### 原因（已在交付源码里定位）

后台顶部「业务 3 / 用户 / 财务 3」和左侧菜单「永续仓单 2、交割仓单 1、提现订单 3」这些红色数字来自 **`t_tip` 表**：

- 用户提交提现 / 充值 / KYC / 合约订单等业务时，后端写入一条 `t_tip` 通知；
- 后台每 5 秒调用 `adminTipAction!getTips.action`，把 `t_tip` 按模型汇总成红点数字；
- **只有对应订单“处理成功”时，业务代码才会删除该通知**（`tipService.deleteTip(...)` 同时删数据库 + 内存缓存，缓存在 data 应用 JVM 里，走 RMI）；
- 所以只要订单还停在「处理中」，红点就不会消失。当前后台那 3 笔提现订单（2024-03-28）是**卖家演示数据**，随 `dkewl.sql` 一起导入的；这类老订单审核时需要管理员**资金密码**，校验不过/报错就会一直挂着，红点自然一直在。

> 修复前 `t_tip` 表里就是 7 条 2024-03 的历史通知（3 提现 + 2 交割 + 1 永续 + 1 在线客服），与后台看到的红点数字完全对得上。

### 解决：新增「气泡通知清理工具页」（上传一个 JSP 即可，不用改代码、不用重启）

文件：`jsp/admin_tip_clear.jsp` → 上传到 `/opt/tomcat9/webapps/admin/admin_tip_clear.jsp`

访问：`https://vexus.us.com/admin/admin_tip_clear.jsp`（需先登录后台）

页面功能：
1. 列出 `t_tip` 全部通知：类型、订单 UUID、创建时间、目标用户、对应订单页链接；
2. 勾选清除 / **清除历史通知（2025 年前）** / **清除全部通知**；
3. 通过后台的 `tipService`（RMI）调用 `deleteTip`，**数据库 + data 应用内存缓存一起清**，清完 5 秒内红点自动消失，**无需重启 Tomcat**；
4. 只清通知红点，**不改任何订单、资金、审核状态**。

> 如果 RMI 不可用（极少见），工具会退化为直接删库并提示你重启 Tomcat。

### 备选方案：SQL

文件：`sql/tip-cleanup.sql`（宝塔 → 数据库 → phpMyAdmin 执行）

```sql
DELETE FROM t_tip WHERE CREATE_TIME < '2025-01-01 00:00:00';  -- 只清历史演示通知
-- DELETE FROM t_tip;                                          -- 或清空全部
```

⚠️ 只执行 SQL 的话，data 应用内存里还有缓存，需重启 Tomcat 红点才会消失；**推荐直接用上面的 JSP 工具**，不用重启。

### 另外：想彻底消掉那 3 笔 2024 老提现订单

- 正常做法：后台 → 提现订单 → 通过/驳回（审核需要管理员**资金密码**；如果没设置/忘了，先去「修改资金密码」页设置）；
- 或者不处理它们，只用工具把红点清掉（订单数据仍保留，不影响前台/资金）。

---

## 二、问题 2：外汇模拟交易设置没有在后台显示/提示

### 现状

线上后台**其实已经有**这个页面：`https://vexus.us.com/admin/forex_paper_config.jsp`（页面标题「外汇模拟交易配置」，能打开、能保存）。
看不到的原因通常有两种：

1. **左侧菜单「外汇模拟配置」指向的文件名不对**：后台菜单指向 `admin_forex_paper_config.jsp`，但线上部署的文件叫 `forex_paper_config.jsp` → 点开 404 / 空白标签页；
2. 原页面只有输入框、**没有参数说明**（比如「上浮幅度」没有说明 0.0066 到底是多少），看起来像"没有提示"。

### 解决：上传 3 个 JSP

| 文件 | 作用 |
|---|---|
| `jsp/forex_paper_config.jsp` | **升级版外汇配置页**：修正「拉盘上浮」参数（明确 **0.0066 = +0.66%，是小数不是百分数**），加实时换算预览（1.11840 → 1.12578）、止盈止损开关说明、配置保存路径/最后修改时间提示、保存成功提示；保存逻辑与原版一致（写入 `/www/wwwroot/vexus/site/forex-paper-config.json`） |
| `jsp/admin_forex_paper_config.jsp` | 兼容入口：自动 302 跳到 `forex_paper_config.jsp`（菜单指向哪个名字都能打开） |
| `jsp/admin_forex_paper_orders.jsp` | 兼容入口：自动 302 跳到 `forex_paper_orders.jsp` |

上传后：
- 菜单点「外汇模拟配置」→ 正常显示配置页（含拉盘/止盈止损/点差/杠杆/品种）；
- 直接访问：`https://vexus.us.com/admin/forex_paper_config.jsp`

---

## 三、上传步骤（宝塔面板）

1. 宝塔 → 文件，进入 Tomcat 的 admin 应用目录（本机部署文档约定为）：
   ```
   /opt/tomcat9/webapps/admin/
   ```
   （如果不确定：`ps -ef | grep tomcat` 看 `catalina.base`，或 `find / -name "login.jsp" -path "*admin*" 2>/dev/null`）
2. **先备份**原文件：`forex_paper_config.jsp` → 复制一份 `.bak.20261122`
3. 上传本包 `jsp/` 下 4 个文件到该目录：
   - `forex_paper_config.jsp`（覆盖）
   - `admin_forex_paper_config.jsp`（新增）
   - `admin_forex_paper_orders.jsp`（新增）
   - `admin_tip_clear.jsp`（新增）
4. 权限：`chown tomcat:tomcat`（或宝塔运行的 www 用户）这些文件；目录可写，否则 JSP 无法编译。
5. **不用重启 Tomcat**：Tomcat 会自动重新编译 JSP（第一次访问稍慢 1~2 秒）。

## 四、验证

1. 打开 `https://vexus.us.com/admin/admin_tip_clear.jsp` → 应看到 7 条左右历史通知；
2. 点「清除历史通知（2025 年前）」→ 提示已清除 N 条 → 顶部「业务/财务」红点在 5 秒内消失（不放心就 Ctrl+F5 刷新后台）；
3. 打开 `https://vexus.us.com/admin/forex_paper_config.jsp` → 应看到：
   - 「拉盘上浮（浮点）」区域：启用开关、持续时间 60 秒、**上浮比例（小数）0.0066**、右侧实时预览 `1.11840 → 1.12578（+0.66%）`；
   - 止盈止损三个开关；点差 0.3；默认杠杆 100；
   - 保存后绿色提示「保存成功！前台按 Ctrl+F5 强刷即可看到最新配置」；
4. 前台 `https://vexus.us.com/tradfi/forex/` 强刷，确认配置生效（页头拉盘徽标/下单面板）。

## 五、注意

- `admin_tip_clear.jsp` 需要后台登录会话才能操作（未登录会提示去登录）；
- 它通过后台已有的 `tipService` RMI 代理删通知，**不会**影响 `t_withdraw` / `t_contract_order` 等业务表；
- 如果上传后页面报 500，请把浏览器地址 + 页面报错（或 Tomcat 日志 `/opt/tomcat9/logs/catalina*.out` 最后 50 行）发我，我按报错修；
- 如果后台点「外汇模拟配置」仍然空白，请把点开后浏览器地址栏的完整 URL 发我（菜单是数据库 `sct_resource` 配的，URL 不对可以直接改数据库菜单项）。
