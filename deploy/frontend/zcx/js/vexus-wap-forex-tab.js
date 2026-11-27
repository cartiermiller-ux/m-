(function () {
  'use strict';
  if (window.__vexusWapForexTab) return;
  window.__vexusWapForexTab = true;

  var style = document.createElement('style');
  style.textContent =
    '.vexus-wap-forex-tab{display:flex;align-items:center;justify-content:center;' +
    'flex:1 1 0;height:100%;padding:0 6px;font-size:14px;font-weight:600;' +
    'color:rgba(255,255,255,.72);cursor:pointer;white-space:nowrap}' +
    '.vexus-wap-forex-tab:active{opacity:.75}';
  document.head.appendChild(style);

  function addTab() {
    if (document.querySelector('.vexus-wap-forex-tab')) return true;
    var texts = ['现货交易', '現貨交易', '永续合约', '永續合約', '交割合约', '交割合約'];
    var nodes = [];
    var all = document.querySelectorAll('div,span,a,button');
    for (var i = 0; i < all.length; i++) {
      var el = all[i];
      if (el.children.length) continue;
      var t = (el.textContent || '').trim();
      if (texts.indexOf(t) >= 0) nodes.push(el);
    }
    if (nodes.length < 3) {
      nodes = [];
      for (var j = 0; j < all.length; j++) {
        var e2 = all[j];
        if (e2.children.length) continue;
        var t2 = (e2.textContent || '').trim();
        for (var k = 0; k < texts.length; k++) {
          if (t2 === texts[k]) { nodes.push(e2); break; }
        }
      }
    }
    if (nodes.length < 3) return false;
    var bar = nodes[0].parentElement;
    if (!bar || nodes.some(function(n){return n.parentElement !== bar;})) {
      var allEls = document.querySelectorAll('div,nav,section,header');
      for (var z = 0; z < allEls.length; z++) {
        var cand = allEls[z];
        var ct = (cand.textContent || '');
        var rr = cand.getBoundingClientRect ? cand.getBoundingClientRect() : null;
        if (rr && rr.top < 260 && rr.height > 20 && rr.height < 120 &&
            ct.indexOf('現貨交易') >= 0 && ct.indexOf('永續合約') >= 0 && ct.indexOf('交割合約') >= 0) {
          bar = cand; break;
        }
      }
    }
    if (!bar) return false;
    if (bar.querySelector('.vexus-wap-forex-tab')) return true;
    var tab = document.createElement('div');
    tab.className = 'vexus-wap-forex-tab';
    tab.textContent = '外匯';
    tab.onclick = function () { location.href = '/tradfi/forex/'; };
    bar.appendChild(tab);
    return true;
  }

  var tries = 0;
  var timer = setInterval(function () {
    tries++;
    if (addTab() || tries > 120) clearInterval(timer);
  }, 500);
  if (document.readyState !== 'loading') setTimeout(addTab, 300);
})();
