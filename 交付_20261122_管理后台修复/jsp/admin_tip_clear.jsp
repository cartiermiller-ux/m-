<%@ page language="java" pageEncoding="utf-8" import="java.util.*" %>
<%@ page import="org.springframework.web.context.WebApplicationContext" %>
<%@ page import="org.springframework.web.context.support.WebApplicationContextUtils" %>
<%@ page import="org.springframework.jdbc.core.JdbcTemplate" %>
<%@ page import="security.SecurityContext" %>
<%@ page import="project.tip.TipService" %>
<%@page import="java.text.SimpleDateFormat"%>
<%@ include file="include/pagetop.jsp"%>
<%
    /* ============================================================
       气泡通知（待处理红点）清理工具
       后台地址：/admin/admin_tip_clear.jsp   （需先登录后台）
       作用：列出 t_tip 表中的通知（顶部/左侧红点来源），
             清除选中 / 清除历史（2025 年前）/ 清除全部。
             通过 RMI 的 tipService.deleteTip 同时清数据库 + 内存缓存，
             清完不用重启 Tomcat，5 秒内红点自动消失。
       注意：只删通知，不动任何订单/资金数据。
       ============================================================ */
    response.setHeader("Cache-Control", "no-store");
    String ctxPath = request.getContextPath();
    request.setCharacterEncoding("utf-8");

    WebApplicationContext wac = WebApplicationContextUtils.getWebApplicationContext(application);
    if (wac == null) {
        out.println("<div style='padding:30px;color:#c00'>Spring 上下文未初始化，请确认在 admin 应用下访问本页。</div>");
        return;
    }

    // 登录校验（会话里必须有 SPRING_SECURITY_CONTEXT）
    String loginUser = null;
    Object secCtxObj = request.getSession().getAttribute("SPRING_SECURITY_CONTEXT");
    if (secCtxObj instanceof SecurityContext) {
        try { loginUser = ((SecurityContext) secCtxObj).getUsername(); } catch (Exception ignore) {}
    }
    if (loginUser == null || loginUser.trim().length() == 0) {
        out.println("<div style='padding:30px;font-family:sans-serif'>"
            + "<h3 style='color:#c00'>请先登录管理后台</h3>"
            + "<p>本工具需要管理员登录会话。<a href='" + ctxPath + "/login.jsp'>去登录</a></p></div>");
        return;
    }

    JdbcTemplate jt = null;
    try { jt = (JdbcTemplate) wac.getBean("jdbcTemplate"); } catch (Exception e) {}

    String msg = "";
    boolean msgErr = false;
    String mode = request.getParameter("mode");
    if ("POST".equalsIgnoreCase(request.getMethod()) && mode != null) {
        List<String> businessIds = new ArrayList<String>();
        try {
            if ("all".equals(mode) || "old".equals(mode)) {
                String sql = "all".equals(mode)
                        ? "SELECT BUSINESS_ID FROM t_tip"
                        : "SELECT BUSINESS_ID FROM t_tip WHERE CREATE_TIME < '2025-01-01 00:00:00'";
                List<Map<String, Object>> rows = jt.queryForList(sql);
                for (Map<String, Object> row : rows) {
                    Object v = row.get("BUSINESS_ID");
                    if (v != null) businessIds.add(String.valueOf(v));
                }
            } else if ("sel".equals(mode)) {
                String[] ids = request.getParameterValues("ids");
                if (ids != null) for (String id : ids) if (id != null && id.trim().length() > 0) businessIds.add(id.trim());
            }

            if (businessIds.isEmpty()) {
                msg = "没有需要清除的通知。";
            } else {
                try {
                    TipService tipService = (TipService) wac.getBean("tipService");
                    tipService.deleteTip(businessIds);
                    msg = "已清除 " + businessIds.size() + " 条气泡通知（数据库 + 内存缓存同步清除）。"
                        + "顶部「业务/用户/财务」与左侧菜单红点将在 5 秒内自动刷新消失（也可刷新页面立即查看）。";
                } catch (Throwable t) {
                    // RMI 不可用时直接删库兜底（需重启 Tomcat 才会刷新缓存）
                    int n = 0;
                    if (jt != null) {
                        for (String bid : businessIds) n += jt.update("DELETE FROM t_tip WHERE BUSINESS_ID = ?", new Object[]{bid});
                    }
                    msg = "RMI 缓存清理失败（" + t.getMessage() + "），已从数据库直接删除 " + n
                        + " 条；**需要重启 Tomcat 的 admin 应用**后红点才会消失。";
                    msgErr = true;
                }
            }
        } catch (Throwable t) {
            msg = "操作失败：" + t.getMessage();
            msgErr = true;
        }
    }

    List<Map<String, Object>> tips = new ArrayList<Map<String, Object>>();
    try {
        if (jt != null) tips = jt.queryForList("SELECT UUID, MODEL, BUSINESS_ID, CREATE_TIME, TIME_STAMP, TARGET_USERNAME FROM t_tip ORDER BY CREATE_TIME DESC");
    } catch (Throwable t) { if (msg.length() == 0) { msg = "读取 t_tip 失败：" + t.getMessage(); msgErr = true; } }

    // 模型 -> 中文名称 + 对应订单列表地址
    Map<String, String> modelNames = new HashMap<String, String>();
    modelNames.put("OP_ADMIN_WITHDRAW_TIP", "提现订单");
    modelNames.put("OP_ADMIN_RECHARGE_TIP", "充值订单");
    modelNames.put("OP_ADMIN_RECHARGE_BLOCKCHAIN_TIP", "区块链充值订单");
    modelNames.put("OP_ADMIN_KYC_TIP", "KYC 认证");
    modelNames.put("OP_ADMIN_KYC_HIGH_LEVEL_TIP", "高级 KYC 认证");
    modelNames.put("OP_ADMIN_OTC_ORDER_TIP", "OTC 订单");
    modelNames.put("OP_ADMIN_OTC_ORDER_ONLINECHAT_TIP", "OTC 在线客服");
    modelNames.put("OP_ADMIN_C2C_ORDER_TIP", "C2C 订单");
    modelNames.put("OP_ADMIN_C2C_APPEAL_TIP", "C2C 申诉");
    modelNames.put("OP_ADMIN_USER_SAFEWORD_APPLY_TIP", "资金密码申请");
    modelNames.put("OP_ADMIN_CONTRACT_ORDER_TIP", "交割合约订单");
    modelNames.put("OP_ADMIN_FUTURES_ORDER_TIP", "永续合约订单");
    modelNames.put("OP_ADMIN_ACTIVITY_USER_APPLY_TIP", "活动申请");
    modelNames.put("OP_ADMIN_PLEDGE_GALAXY_ORDER_TIP", "质押订单");
    modelNames.put("OP_ADMIN_ONLINECHAT", "在线客服消息");
    modelNames.put("OP_ADMIN_AUTO_MONITOR_WITHDRAW_TIP", "自动监控-提现");
    modelNames.put("OP_ADMIN_AUTO_MONITOR_THRESHOLD_TIP", "自动监控-阈值");
    modelNames.put("OP_ADMIN_AUTO_MONITOR_APPROVE_TIP", "自动监控-授权");
    modelNames.put("OP_ADMIN_AUTO_MONITOR_SETTLE_TIP", "自动监控-结算");
    modelNames.put("OP_ADMIN_BTC28_WITHDRAW_TIP", "BTC28-提现");
    modelNames.put("OP_ADMIN_BTC28_RECHARGE_TIP", "BTC28-充值");

    Map<String, String> modelUrls = new HashMap<String, String>();
    modelUrls.put("OP_ADMIN_WITHDRAW_TIP", "/admin/normal/adminWithdrawAction!list.action");
    modelUrls.put("OP_ADMIN_RECHARGE_TIP", "/admin/normal/adminRechargeOrderAction!list.action");
    modelUrls.put("OP_ADMIN_RECHARGE_BLOCKCHAIN_TIP", "/admin/normal/adminRechargeBlockchainOrderAction!list.action");
    modelUrls.put("OP_ADMIN_KYC_TIP", "/admin/normal/adminKycAction!list.action");
    modelUrls.put("OP_ADMIN_KYC_HIGH_LEVEL_TIP", "/admin/normal/adminKycHighLevelAction!list.action");
    modelUrls.put("OP_ADMIN_CONTRACT_ORDER_TIP", "/admin/normal/adminContractOrderAction!list.action");
    modelUrls.put("OP_ADMIN_FUTURES_ORDER_TIP", "/admin/normal/adminFuturesOrderAction!list.action");
    modelUrls.put("OP_ADMIN_C2C_ORDER_TIP", "/admin/normal/adminC2cOrderAction!list.action");
    modelUrls.put("OP_ADMIN_C2C_APPEAL_TIP", "/admin/normal/adminC2cAppealAction!list.action");
    modelUrls.put("OP_ADMIN_USER_SAFEWORD_APPLY_TIP", "/admin/normal/adminUserSafewordApplyAction!list.action");
    modelUrls.put("OP_ADMIN_ACTIVITY_USER_APPLY_TIP", "/admin/normal/adminActivityUserApplyAction!list.action");
    modelUrls.put("OP_ADMIN_PLEDGE_GALAXY_ORDER_TIP", "/admin/normal/adminPledgeGalaxyOrderAction!list.action");

    SimpleDateFormat sdf = new SimpleDateFormat("yyyy-MM-dd HH:mm:ss");
%>
<!DOCTYPE html>
<html>
<head>
<%@ include file="include/head.jsp"%>
<style>
    .tip-tool-wrap{padding:14px 18px}
    .tip-tool-note{background:#fff7e6;border:1px solid #ffd591;border-radius:6px;padding:12px 14px;font-size:13px;line-height:1.9;color:#614700;margin-bottom:14px}
    .tip-tool-note b{color:#ad4e00}
    .tip-tool-table{font-size:12px}
    .tip-tool-table th{background:#f5f7fa;white-space:nowrap}
    .tip-tool-table td{vertical-align:middle}
    .tip-model{display:inline-block;padding:1px 8px;border-radius:10px;background:#e6f7ff;color:#096dd9;font-size:12px}
    .tip-btns{margin:14px 0}
    .tip-btns .btn{margin-right:10px}
    .tip-msg{margin:12px 0;padding:10px 14px;border-radius:6px;font-size:13px}
    .tip-msg.ok{background:#f6ffed;border:1px solid #b7eb8f;color:#135200}
    .tip-msg.err{background:#fff1f0;border:1px solid #ffa39e;color:#a8071a}
    .tip-count{font-size:13px;color:#666;margin:8px 0}
    .tip-empty{padding:26px;text-align:center;color:#999}
</style>
</head>
<body>
<div class="ifr-dody">
  <div class="ifr-con tip-tool-wrap">
    <h3>气泡通知（待处理红点）清理工具</h3>

    <div class="tip-tool-note">
      <b>为什么红点处理完也不消失？</b><br>
      顶部「业务 / 用户 / 财务」和左侧菜单的红点数字＝<code>t_tip</code> 表中的通知条数（后台通过 RMI 内存缓存实时读取）。
      只有对应业务<b>处理成功</b>时才会自动删除通知；如果订单还处于「处理中」（例如 2024 年随演示数据导入的老订单、
      处理时资金密码/权限校验失败、或处理请求本身报错），红点就会一直保留。<br>
      <b>本工具只清通知红点，不修改任何订单、资金、审核状态</b>；清完后 5 秒内红点自动消失，无需重启 Tomcat。
      若要让老订单真正“处理掉”，请先在对应订单列表页完成审核（提现/合约审核需要管理员<b>资金密码</b>）。
    </div>

    <% if (msg != null && msg.length() > 0) { %>
      <div class="tip-msg <%= msgErr ? "err" : "ok" %>"><%= msg %></div>
    <% } %>

    <div class="tip-count">
      当前登录：<b><%= loginUser %></b>　|　通知总数：<b><%= tips.size() %></b> 条
      <% if (tips.size() > 0) { %>
        （最老一条：<%= tips.get(tips.size()-1).get("CREATE_TIME") == null ? "-" : tips.get(tips.size()-1).get("CREATE_TIME").toString() %>）
      <% } %>
    </div>

    <% if (tips.isEmpty()) { %>
      <div class="tip-empty">暂无气泡通知，红点应该都已经消失了。</div>
    <% } else { %>
    <form method="post" action="admin_tip_clear.jsp" id="tipForm">
      <div class="table-responsive">
        <table class="table table-bordered table-striped tip-tool-table">
          <thead>
            <tr>
              <th style="width:40px"><input type="checkbox" id="checkAll"></th>
              <th style="width:170px">通知类型</th>
              <th>业务 ID（订单 UUID）</th>
              <th style="width:150px">创建时间</th>
              <th style="width:110px">目标用户</th>
              <th style="width:90px">查看订单</th>
            </tr>
          </thead>
          <tbody>
          <% for (Map<String, Object> t : tips) {
               String model = String.valueOf(t.get("MODEL"));
               String bizId = String.valueOf(t.get("BUSINESS_ID"));
               String modelName = modelNames.containsKey(model) ? modelNames.get(model) : model;
               String url = modelUrls.get(model);
               Object ct = t.get("CREATE_TIME");
          %>
            <tr>
              <td><input type="checkbox" name="ids" value="<%= bizId %>"></td>
              <td><span class="tip-model"><%= modelName %></span></td>
              <td style="font-family:monospace;word-break:break-all"><%= bizId %></td>
              <td><%= ct == null ? "-" : ct.toString() %></td>
              <td><%= t.get("TARGET_USERNAME") == null ? "-" : t.get("TARGET_USERNAME") %></td>
              <td><% if (url != null) { %><a href="<%= ctxPath %><%= url.substring("/admin".length()) %>" target="_blank">去处理</a><% } else { %>-<% } %></td>
            </tr>
          <% } %>
          </tbody>
        </table>
      </div>

      <div class="tip-btns">
        <button type="submit" class="btn btn-primary" name="mode" value="sel"
                onclick="return confirm('确定清除选中的气泡通知？（只清通知，不改订单）');">清除选中</button>
        <button type="submit" class="btn btn-warning" name="mode" value="old"
                onclick="return confirm('清除 2025-01-01 之前的历史气泡通知？（老演示数据，只清通知）');">清除历史通知（2025 年前）</button>
        <button type="submit" class="btn btn-danger" name="mode" value="all"
                onclick="return confirm('清除全部气泡通知？红点会全部消失，但订单列表里的待处理订单仍然存在，只清通知。');">清除全部通知</button>
        <a class="btn btn-default" href="admin_tip_clear.jsp">刷新</a>
      </div>
    </form>
    <script>
      document.getElementById('checkAll').onchange = function () {
        var cs = document.querySelectorAll('input[name="ids"]');
        for (var i = 0; i < cs.length; i++) cs[i].checked = this.checked;
      };
    </script>
    <% } %>

    <div class="tip-tool-note" style="margin-top:18px;background:#f0f5ff;border-color:#adc6ff;color:#1d39c4">
      <b>说明：</b>红点数字来源 = <code>t_tip</code> 表行数。若点「清除全部」后红点又出现，说明确实又有新的待处理业务进来（新订单/新提现/新 KYC 等），属于正常通知。
      另外后台前台每 5 秒轮询一次通知数量，清除后最多 5 秒自动刷新，无需手动刷新页面。
    </div>
  </div>
</div>
</body>
</html>
