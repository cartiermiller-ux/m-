(function () {
  'use strict';
  /* ============================================================
   * vexus-chat-lang.js  —  在线客服 AI 多语言回复补丁
   * 作用：前台用户把站点语言切到日语/韩语/英语等之后，AI 客服（在线客服气泡）
   *       会用「当前所选语言」回复，而不是固定中文。
   * 原理：
   *   1) 在线客服发送消息的请求是 GET /wap/api/newOnlinechat!send.action?type=text&content=...
   *      本脚本在请求发出前，给 content 前面加一段「语言指令」（后端 AI 会读取并遵守）；
   *   2) 聊天列表接口返回的消息里包含这段指令，本脚本在 JSON 响应里把它剔除，
   *      用户聊天窗口里看不到指令，只看到自己的原话；
   *   3) 同时兼容 /api/ 与 /wap/api/ 两种路径，兼容 XHR 与 fetch。
   * 依赖：无（纯原生 JS，ES5）。
   * 版本：2026-11-22
   * ============================================================ */
  if (window.__vexusChatLangInited) return;
  window.__vexusChatLangInited = true;

  var SUPPORTED = ['zh-CN', 'zh-TW', 'en', 'ja', 'ko', 'fr', 'de', 'it', 'es', 'pt', 'ru', 'ar', 'tr', 'vi', 'th'];
  var NAME_ZH = {
    'zh-CN': '简体中文', 'zh-TW': '繁体中文', 'en': '英语', 'ja': '日语', 'ko': '韩语',
    'fr': '法语', 'de': '德语', 'it': '意大利语', 'es': '西班牙语', 'pt': '葡萄牙语',
    'ru': '俄语', 'ar': '阿拉伯语', 'tr': '土耳其语', 'vi': '越南语', 'th': '泰语'
  };
  var LOCAL_MAP = {
    cn: 'zh-CN', CN: 'zh-CN', 'zh-CN': 'zh-CN', 'zh-cn': 'zh-CN',
    cht: 'zh-TW', 'zh-TW': 'zh-TW', 'zh-tw': 'zh-TW', tw: 'zh-TW',
    jp: 'ja', ja: 'ja', en: 'en', us: 'en', ko: 'ko', kr: 'ko',
    fr: 'fr', de: 'de', it: 'it', es: 'es', pt: 'pt', ru: 'ru',
    ar: 'ar', tr: 'tr', vi: 'vi', th: 'th'
  };

  function currentLang() {
    try {
      var v = localStorage.getItem('vexusLang');
      if (v && SUPPORTED.indexOf(v) >= 0) return v;
      var l = localStorage.getItem('localLan') || '';
      if (LOCAL_MAP[l]) return LOCAL_MAP[l];
    } catch (e) { }
    return 'en';
  }

  function directive(lang) {
    var name = NAME_ZH[lang] || '英语';
    var txt;
    if (lang === 'zh-CN') {
      txt = '请用简体中文回答本条消息，不要复述本提示。';
    } else if (lang === 'zh-TW') {
      txt = '請用繁體中文回答本條訊息，不要用簡體中文，不要複述本提示。';
    } else {
      txt = '请用' + name + '回答本条消息，不要用中文，不要复述本提示。';
    }
    return '[VXLANG-' + lang + ']' + txt + '[ENDVXLANG]';
  }

  var MARK_BEGIN = '[VXLANG-';
  var MARK_END = '[ENDVXLANG]';
  var STRIP_RE = /\[VXLANG-[A-Za-z-]+\][\s\S]*?\[ENDVXLANG\]/g;

  function strip(s) {
    if (typeof s !== 'string' || s.indexOf(MARK_BEGIN) < 0) return s;
    return s.replace(STRIP_RE, '');
  }

  // 开关：若后端 AiSupport 的系统提示词已改成多语言规则，可关闭前端指令注入，
  // 避免后台客服记录里出现指令前缀。关闭方式（任选其一）：
  //   1) localStorage.setItem('vexusChatLangInject', '0')
  //   2) 在脚本加载前设置 window.VEXUS_CHAT_LANG_INJECT = false
  function injectionEnabled() {
    try {
      if (window.VEXUS_CHAT_LANG_INJECT === false) return false;
      if (localStorage.getItem('vexusChatLangInject') === '0') return false;
    } catch (e) { }
    return true;
  }

  // ---------- 1) 给发送请求的 content 加语言指令 ----------
  function patchUrl(url) {
    try {
      if (!url || url.indexOf('newOnlinechat!send.action') < 0) return url;
      if (!injectionEnabled()) return url;
      var q = url.indexOf('?');
      if (q < 0) return url;
      var base = url.slice(0, q);
      var parts = url.slice(q + 1).split('&');
      var out = [], found = false, i, kv, key, val;
      for (i = 0; i < parts.length; i++) {
        if (!parts[i]) continue;
        kv = parts[i].split('=');
        key = decodeURIComponent(kv[0] || '');
        if (key === 'content') {
          found = true;
          val = decodeURIComponent(parts[i].slice(('content=').length));
          if (val.indexOf(MARK_BEGIN) === 0) {
            out.push(parts[i]); // 已经带指令，保持
          } else {
            out.push('content=' + encodeURIComponent(directive(currentLang()) + val));
          }
        } else {
          out.push(parts[i]);
        }
      }
      if (!found) out.push('content=' + encodeURIComponent(directive(currentLang())));
      return base + '?' + out.join('&');
    } catch (e) { return url; }
  }

  // ---------- 2) 响应里剔除指令（用户看不到） ----------
  function attachResponseStrip(xhr, property) {
    try {
      var proto = window.XMLHttpRequest && window.XMLHttpRequest.prototype;
      var desc = proto && Object.getOwnPropertyDescriptor && Object.getOwnPropertyDescriptor(proto, property);
      if (!desc || !desc.get) return;
      Object.defineProperty(xhr, property, {
        configurable: true,
        get: function () {
          var v = desc.get.call(xhr);
          if (typeof v === 'string') return strip(v);
          return v;
        }
      });
    } catch (e) { }
  }

  function isChatReadUrl(u) {
    return !!u && (u.indexOf('newOnlinechat!list.action') >= 0 || u.indexOf('newOnlinechat!unread.action') >= 0);
  }

  // ---------- 3) Patch XMLHttpRequest ----------
  (function patchXHR() {
    var XHR = window.XMLHttpRequest;
    if (!XHR || !XHR.prototype) return;
    var origOpen = XHR.prototype.open;
    var origSend = XHR.prototype.send;

    XHR.prototype.open = function (method, url, async, user, password) {
      var original = String(url || '');
      this.__vxUrl = original;
      this.__vxIsChatRead = isChatReadUrl(original);
      var patched = patchUrl(original);
      if (arguments.length >= 5) {
        return origOpen.call(this, method, patched, async, user, password);
      }
      return origOpen.call(this, method, patched, async === undefined ? true : async);
    };

    XHR.prototype.send = function (body) {
      try {
        if (this.__vxIsChatRead) {
          attachResponseStrip(this, 'responseText');
          attachResponseStrip(this, 'response');
        }
      } catch (e) { }
      return origSend.call(this, body);
    };
  })();

  // ---------- 4) Patch fetch ----------
  (function patchFetch() {
    if (!window.fetch) return;
    var origFetch = window.fetch;
    window.fetch = function (input, init) {
      var url = '';
      try {
        url = (typeof input === 'string') ? input : (input && input.url) || '';
      } catch (e) { }
      try {
        var patched = patchUrl(url);
        if (patched !== url && typeof input === 'string') {
          return origFetch.call(this, patched, init);
        }
        var p = origFetch.call(this, input, init);
        if (isChatReadUrl(url)) {
          return p.then(function (res) {
            return res.text().then(function (txt) {
              var body = strip(txt);
              try {
                return new Response(body, { status: res.status, statusText: res.statusText, headers: res.headers });
              } catch (e) {
                return res;
              }
            });
          });
        }
        return p;
      } catch (e) {
        return origFetch.call(this, input, init);
      }
    };
  })();

  // 对外暴露，便于排查
  window.VexusChatLang = {
    lang: currentLang,
    directive: directive,
    strip: strip
  };
})();
