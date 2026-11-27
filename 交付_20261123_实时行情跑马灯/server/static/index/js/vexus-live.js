/*!
 * vexus-live.js — 丝滑实时行情 + 闪信号灯（2026-11-24）
 * 1) 每 1 秒轮询 /index/index/quotelist
 * 2) 当前产品价格：数字做 550ms 平滑滚动，不再“一跳一跳”
 * 3) 价格旁生成“呼吸信号灯”，每次跳动闪绿/闪红 + 价格底色闪烁
 * 4) 不生成任何滚动条/跑马灯（跑马灯已按需求移除）
 */
(function () {
  'use strict';
  if (window.__vexusLiveInited) { return; }
  window.__vexusLiveInited = true;

  var API = '/index/index/quotelist';
  var POLL_MS = 1000;
  var PRICE_SELECTORS = ['.shuju1 .now', '.data-price', '.col-nowprice', '.newprice', '.now'];
  var ANIM_MS = 550;
  var lastTickPrice = null;

  /* ---------- 样式 ---------- */
  function injectStyle() {
    var css =
      '#vxSignal{display:inline-block;width:8px;height:8px;border-radius:50%;margin-left:7px;vertical-align:middle;' +
      'background:#0ecb81;box-shadow:0 0 6px rgba(14,203,129,.85);animation:vxbreath 1.1s ease-in-out infinite;' +
      'transition:background .2s,box-shadow .2s;}' +
      '#vxSignal.down{background:#f6465d;box-shadow:0 0 6px rgba(246,70,93,.85);}' +
      '#vxSignal.flash{animation:vxping .55s ease;}' +
      '.vx-flash-up{animation:vxflashup .55s ease;}' +
      '.vx-flash-down{animation:vxflashdown .55s ease;}' +
      '@keyframes vxbreath{0%,100%{opacity:.35;transform:scale(.82);}50%{opacity:1;transform:scale(1.12);}}' +
      '@keyframes vxping{0%{box-shadow:0 0 0 0 rgba(255,255,255,.85),0 0 10px rgba(255,255,255,.9);}100%{box-shadow:0 0 0 9px rgba(255,255,255,0),0 0 4px rgba(255,255,255,.2);}}' +
      '@keyframes vxflashup{0%{background:rgba(14,203,129,.32);}100%{background:transparent;}}' +
      '@keyframes vxflashdown{0%{background:rgba(246,70,93,.30);}100%{background:transparent;}}';
    var s = document.createElement('style');
    s.type = 'text/css';
    s.appendChild(document.createTextNode(css));
    (document.head || document.documentElement).appendChild(s);
  }

  /* ---------- 当前产品 pid ---------- */
  function currentPid() {
    try {
      if (typeof order_pid !== 'undefined' && order_pid) { return String(order_pid); }
      var m = location.pathname.match(/\/pid\/(\d+)/);
      if (m) { return m[1]; }
    } catch (e) { }
    return null;
  }

  /* ---------- 信号灯 ---------- */
  function ensureSignal() {
    if (document.getElementById('vxSignal')) { return document.getElementById('vxSignal'); }
    var price = document.querySelector('.shuju1 .now') || document.querySelector('.data-price');
    var dot = document.createElement('span');
    dot.id = 'vxSignal';
    dot.title = '实时行情';
    if (price && price.parentNode) {
      price.parentNode.insertBefore(dot, price.nextSibling);
    } else {
      document.body.appendChild(dot);
    }
    return dot;
  }

  function pulse(dot, dir) {
    if (!dot) { return; }
    dot.classList.remove('flash');
    void dot.offsetWidth;
    dot.classList.add('flash');
    if (dir === 'down') { dot.classList.add('down'); } else { dot.classList.remove('down'); }
    setTimeout(function () { dot.classList.remove('flash'); }, 600);
  }

  /* ---------- 数字平滑动画 ---------- */
  function formatLike(sample, v) {
    var dot = sample.indexOf('.');
    var dec = dot >= 0 ? sample.length - dot - 1 : 0;
    if (dec > 8) { dec = 8; }
    return v.toFixed(dec);
  }

  function animateTo(el, targetText, dir) {
    var sample = targetText;
    var target = parseFloat(targetText);
    var old = parseFloat(el.getAttribute('data-vx-price'));
    if (isNaN(old)) { old = parseFloat(el.textContent); }
    el.setAttribute('data-vx-price', targetText);
    if (isNaN(old) || isNaN(target) || old === target) {
      el.textContent = targetText;
      return;
    }
    var start = null;
    function step(ts) {
      if (!start) { start = ts; }
      var k = (ts - start) / ANIM_MS;
      if (k >= 1) { el.textContent = targetText; return; }
      var v = old + (target - old) * (1 - Math.pow(1 - k, 3));
      el.textContent = formatLike(sample, v);
      requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
    el.classList.remove('vx-flash-up', 'vx-flash-down');
    void el.offsetWidth;
    el.classList.add(dir === 'down' ? 'vx-flash-down' : 'vx-flash-up');
    setTimeout(function () { el.classList.remove('vx-flash-up', 'vx-flash-down'); }, 700);
  }

  /* ---------- 同步页面价格 ---------- */
  function syncPagePrice(list) {
    var pid = currentPid();
    if (!pid) { return; }
    var row = null;
    for (var i = 0; i < list.length; i++) {
      if (String(list[i].pid) === pid) { row = list[i]; break; }
    }
    if (!row) { return; }
    var dot = ensureSignal();
    var changed = false;
    var tickDir = row.dir;
    var priceNum = parseFloat(row.price);
    if (lastTickPrice !== null && !isNaN(priceNum) && priceNum !== lastTickPrice) {
      tickDir = priceNum > lastTickPrice ? 'up' : 'down';
    }
    if (!isNaN(priceNum)) { lastTickPrice = priceNum; }
    var dir = tickDir;
    for (var k = 0; k < PRICE_SELECTORS.length; k++) {
      var els = document.querySelectorAll(PRICE_SELECTORS[k]);
      for (var j = 0; j < els.length; j++) {
        var el = els[j];
        if (el.children.length > 0) { continue; }
        var cur = el.getAttribute('data-vx-price');
        if (cur !== row.price) { changed = true; }
        animateTo(el, row.price, dir);
      }
    }
    // 涨跌额 / 涨跌幅
    var chajia = document.getElementById('chajia');
    var zhangfu = document.getElementById('zhangfu');
    if (chajia) { chajia.textContent = (row.chg > 0 ? '+' : '') + row.chg; chajia.style.color = row.dir === 'down' ? '#f6465d' : '#0ecb81'; }
    if (zhangfu) { zhangfu.textContent = (row.dir === 'up' ? '+' : '') + row.rate + '%'; zhangfu.style.color = row.dir === 'down' ? '#f6465d' : '#0ecb81'; }
    if (changed) { pulse(dot, dir); }
  }

  /* ---------- 轮询 ---------- */
  function poll() {
    var xhr = new XMLHttpRequest();
    xhr.open('GET', API + '?_=' + Date.now(), true);
    xhr.onreadystatechange = function () {
      if (xhr.readyState !== 4 || xhr.status !== 200) { return; }
      var data = null;
      try { data = JSON.parse(xhr.responseText); } catch (e) { return; }
      if (!data || !data.list || !data.list.length) { return; }
      syncPagePrice(data.list);
    };
    try { xhr.send(); } catch (e) { }
  }

  function start() {
    injectStyle();
    ensureSignal();
    poll();
    setInterval(poll, POLL_MS);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
