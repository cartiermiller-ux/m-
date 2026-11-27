<%@ page language="java" pageEncoding="utf-8" %>
<%
    /* 兼容入口：部分后台菜单把它指向 admin_forex_paper_config.jsp，这里 302 到实际页面 */
    response.sendRedirect(request.getContextPath() + "/forex_paper_config.jsp");
%>
