(function () {
  'use strict';
  /* ============================================================
   * vexus-chat.js  —  在线客服快捷提问（多语言）
   * 2026-11-22 升级：按当前站点语言（vexusLang / localLan）显示对应语言的
   *                快捷问题，切换语言后自动重建；配合 vexus-chat-lang.js
   *                让 AI 客服按当前语言回复。
   * ============================================================ */
  if (window.__vexusChatQuickInited) return;
  window.__vexusChatQuickInited = true;

  var SUPPORTED = ['zh-CN', 'zh-TW', 'en', 'ja', 'ko', 'fr', 'de', 'it', 'es', 'pt', 'ru', 'ar', 'tr', 'vi', 'th'];
  var LOCAL_MAP = {
    cn: 'zh-CN', CN: 'zh-CN', 'zh-CN': 'zh-CN', cht: 'zh-TW', 'zh-TW': 'zh-TW',
    jp: 'ja', ja: 'ja', en: 'en', ko: 'ko', kr: 'ko', fr: 'fr', de: 'de',
    it: 'it', es: 'es', pt: 'pt', ru: 'ru', ar: 'ar', tr: 'tr', vi: 'vi', th: 'th'
  };
  var QUICK = {
    'zh-CN': ['如何充值？', '如何提现？', 'KYC 认证怎么做？', '手续费多少？', '如何联系人工？'],
    'zh-TW': ['如何充值？', '如何提現？', 'KYC 認證怎麼做？', '手續費多少？', '如何聯繫人工？'],
    'en': ['How to deposit?', 'How to withdraw?', 'KYC verification?', 'What are the fees?', 'Human support'],
    'ja': ['入金方法は？', '出金方法は？', 'KYC認証は？', '手数料は？', '人工サポートへ'],
    'ko': ['입금 방법은?', '출금 방법은?', 'KYC 인증은?', '수수료는?', '상담원 연결'],
    'fr': ['Comment déposer ?', 'Comment retirer ?', 'Vérification KYC ?', 'Quels frais ?', 'Support humain'],
    'de': ['Wie einzahlen?', 'Wie auszahlen?', 'KYC-Prüfung?', 'Welche Gebühren?', 'Menschlicher Support'],
    'it': ['Come depositare?', 'Come prelevare?', 'Verifica KYC?', 'Quali commissioni?', 'Supporto umano'],
    'es': ['¿Cómo depositar?', '¿Cómo retirar?', '¿Verificación KYC?', '¿Cuáles son las comisiones?', 'Soporte humano'],
    'pt': ['Como depositar?', 'Como sacar?', 'Verificação KYC?', 'Quais as taxas?', 'Suporte humano'],
    'ru': ['Как пополнить?', 'Как вывести?', 'Верификация KYC?', 'Какие комиссии?', 'Оператор поддержки'],
    'ar': ['كيف يتم الإيداع؟', 'كيف يتم السحب؟', 'التحقق من KYC؟', 'ما هي الرسوم؟', 'الدعم البشري'],
    'tr': ['Nasıl para yatırılır?', 'Nasıl çekilir?', 'KYC doğrulaması?', 'Ücretler nedir?', 'İnsan desteği'],
    'vi': ['Nạp tiền thế nào?', 'Rút tiền thế nào?', 'Xác minh KYC?', 'Phí giao dịch?', 'Hỗ trợ nhân viên'],
    'th': ['ฝากเงินอย่างไร?', 'ถอนเงินอย่างไร?', 'ยืนยัน KYC?', 'ค่าธรรมเนียม?', 'ติดต่อแอดมิน']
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

  var style = document.createElement('style');
  style.textContent =
    '.vexus-chat-quick{display:flex;flex-wrap:wrap;gap:6px;padding:8px 12px 2px;background:transparent}' +
    '.vexus-chat-quick button{height:26px;padding:0 10px;border-radius:13px;border:1px solid rgba(167,139,250,.35);' +
    'background:rgba(124,92,255,.16);color:#d9ccff;font-size:11px;cursor:pointer;white-space:nowrap}' +
    '.vexus-chat-quick button:hover{background:rgba(124,92,255,.32);color:#fff}' +
    '.vexus-chat-ai-badge{display:inline-flex;align-items:center;height:16px;padding:0 5px;margin-right:4px;border-radius:4px;' +
    'background:rgba(124,92,255,.35);color:#e2d6ff;font-size:9px;vertical-align:middle}';
  document.head.appendChild(style);

  function sendText(kefu, text) {
    var input = kefu.querySelector('.input-box input[type=text]');
    if (!input) return false;
    try {
      var setter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set;
      setter.call(input, text);
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      input.focus();
      ['keydown', 'keypress', 'keyup'].forEach(function (type) {
        input.dispatchEvent(new KeyboardEvent(type, {
          key: 'Enter', code: 'Enter', keyCode: 13, which: 13, bubbles: true, cancelable: true
        }));
      });
      var box = kefu.querySelector('.input-box');
      var imgs = box ? box.querySelectorAll('img') : [];
      if (imgs.length) {
        setTimeout(function () { imgs[imgs.length - 1].click(); }, 60);
      }
      return true;
    } catch (e) {
      return false;
    }
  }

  function ensureQuick() {
    var kefu = document.querySelector('.kefu');
    if (!kefu) return;
    var chat = kefu.querySelector('.chat') || kefu;
    var lang = currentLang();
    var existing = chat.querySelector('.vexus-chat-quick');
    if (existing) {
      if (existing.getAttribute('data-lang') === lang) return;
      if (existing.parentNode) existing.parentNode.removeChild(existing);
    }
    var inputBox = chat.querySelector('.input-box');
    if (!inputBox) return;
    var qs = QUICK[lang] || QUICK.en;
    var row = document.createElement('div');
    row.className = 'vexus-chat-quick';
    row.setAttribute('data-lang', lang);
    qs.forEach(function (q) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = q;
      b.addEventListener('click', function () { sendText(kefu, q); });
      row.appendChild(b);
    });
    inputBox.parentNode.insertBefore(row, inputBox);
  }

  setInterval(ensureQuick, 600);
  try {
    var mo = new MutationObserver(function () { ensureQuick(); });
    mo.observe(document.body, { childList: true, subtree: true });
  } catch (e) { }
  document.addEventListener('vexus-i18n-ready', function () { setTimeout(ensureQuick, 200); });
})();
