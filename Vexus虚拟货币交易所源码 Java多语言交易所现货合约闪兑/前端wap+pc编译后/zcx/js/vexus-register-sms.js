(function () {
  'use strict';

  var MOUNT_ID = 'vx-sms-reg-entry';
  var MODAL_ID = 'vx-sms-reg-modal';
  var styleDone = false;

  function isRegisterPage() {
    return location.hash === '#/register' || location.hash.indexOf('#/register?') === 0;
  }

  function addStyle() {
    if (styleDone) return;
    styleDone = true;
    var css = ''
      + '#vx-sms-reg-entry{margin:0 auto 18px;max-width:420px;text-align:center;position:relative;z-index:5}'
      + '#vx-sms-reg-entry button{width:100%;height:46px;border-radius:10px;border:1px solid rgba(167,139,250,.55);'
      + 'background:linear-gradient(90deg,rgba(124,92,255,.28),rgba(56,189,248,.18));color:#e9e3ff;font-size:14px;font-weight:700;cursor:pointer}'
      + '#vx-sms-reg-entry button:hover{background:linear-gradient(90deg,rgba(124,92,255,.45),rgba(56,189,248,.3));color:#fff}'
      + '#vx-sms-reg-modal{position:fixed;inset:0;z-index:999999;background:rgba(4,3,12,.78);backdrop-filter:blur(10px);display:flex;align-items:center;justify-content:center;padding:16px}'
      + '#vx-sms-reg-card{width:100%;max-width:430px;max-height:92vh;overflow:auto;background:linear-gradient(160deg,#1b1733,#0c0a18);border:1px solid rgba(255,255,255,.14);border-radius:18px;box-shadow:0 30px 90px rgba(0,0,0,.65);padding:24px 22px;color:#fff;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif}'
      + '#vx-sms-reg-card h3{margin:0 0 6px;font-size:21px;font-weight:800}'
      + '#vx-sms-reg-card .vx-sub{color:rgba(255,255,255,.45);font-size:12px;margin-bottom:16px}'
      + '#vx-sms-reg-card .vx-close{position:absolute;top:12px;right:14px;border:0;background:transparent;color:rgba(255,255,255,.6);font-size:22px;cursor:pointer}'
      + '#vx-sms-reg-card{position:relative}'
      + '#vx-sms-reg-card label{display:block;font-size:12px;color:rgba(255,255,255,.62);margin:12px 0 6px}'
      + '#vx-sms-reg-card input{width:100%;height:42px;border-radius:9px;border:1px solid rgba(255,255,255,.16);background:rgba(255,255,255,.06);color:#fff;padding:0 12px;outline:none;font-size:14px;box-sizing:border-box}'
      + '#vx-sms-reg-card input:focus{border-color:rgba(167,139,250,.75)}'
      + '#vx-sms-reg-card .vx-row{display:flex;gap:8px}'
      + '#vx-sms-reg-card .vx-row .vx-cc{flex:0 0 78px;text-align:center}'
      + '#vx-sms-reg-card .vx-row .vx-phone{flex:1}'
      + '#vx-sms-reg-card .vx-code{flex:1}'
      + '#vx-sms-reg-card .vx-send{flex:0 0 118px;height:42px;border-radius:9px;border:1px solid rgba(167,139,250,.5);background:rgba(124,92,255,.18);color:#d8ccff;font-size:13px;cursor:pointer}'
      + '#vx-sms-reg-card .vx-send:disabled{opacity:.5;cursor:not-allowed}'
      + '#vx-sms-reg-card .vx-submit{width:100%;height:46px;margin-top:18px;border:0;border-radius:10px;background:linear-gradient(92deg,#7c5cff,#38bdf8);color:#fff;font-size:15px;font-weight:800;cursor:pointer}'
      + '#vx-sms-reg-card .vx-msg{min-height:18px;margin-top:10px;font-size:12px;color:#ff8aa0}'
      + '#vx-sms-reg-card .vx-msg.ok{color:#25d6a2}'
      + '#vx-sms-reg-card .vx-help{font-size:11px;color:rgba(255,255,255,.35);margin-top:10px;line-height:1.6}'
      + '@media(max-width:480px){#vx-sms-reg-card{padding:20px 16px}#vx-sms-reg-entry{max-width:92%}}';
    var style = document.createElement('style');
    style.id = 'vx-sms-reg-style';
    style.appendChild(document.createTextNode(css));
    document.head.appendChild(style);
  }

  function msg(text, ok) {
    var m = document.getElementById('vx-sms-msg');
    if (!m) return;
    m.textContent = text || '';
    m.className = 'vx-msg' + (ok ? ' ok' : '');
  }

  function closeModal() {
    var m = document.getElementById(MODAL_ID);
    if (m) m.remove();
  }

  function openModal() {
    if (document.getElementById(MODAL_ID)) return;
    addStyle();
    var wrap = document.createElement('div');
    wrap.id = MODAL_ID;
    wrap.innerHTML = ''
      + '<div id="vx-sms-reg-card">'
      + '<button class="vx-close" type="button">×</button>'
      + '<h3>手机号注册</h3>'
      + '<div class="vx-sub">使用手机号 + 短信验证码创建 VEXUS 账户</div>'
      + '<label>手机号</label>'
      + '<div class="vx-row"><input class="vx-cc" id="vx-sms-cc" value="86" placeholder="区号">'
      + '<input class="vx-phone" id="vx-sms-phone" placeholder="请输入手机号" inputmode="numeric"></div>'
      + '<label>短信验证码</label>'
      + '<div class="vx-row"><input class="vx-code" id="vx-sms-code" placeholder="请输入验证码" inputmode="numeric" maxlength="6">'
      + '<button class="vx-send" id="vx-sms-send" type="button">获取验证码</button></div>'
      + '<label>登录密码</label>'
      + '<input id="vx-sms-pwd" type="password" placeholder="6-12 位密码">'
      + '<label>确认登录密码</label>'
      + '<input id="vx-sms-pwd2" type="password" placeholder="再次输入密码">'
      + '<label>资金密码</label>'
      + '<input id="vx-sms-fund" type="password" placeholder="6 位数字资金密码" inputmode="numeric" maxlength="6">'
      + '<label>邀请码（选填）</label>'
      + '<input id="vx-sms-invite" placeholder="邀请码">'
      + '<button class="vx-submit" id="vx-sms-submit" type="button">注册</button>'
      + '<div class="vx-msg" id="vx-sms-msg"></div>'
      + '<div class="vx-help">验证码由 Laaffic 短信通道发送；如未收到请检查手机号或稍后重试。</div>'
      + '</div>';
    document.body.appendChild(wrap);
    wrap.querySelector('.vx-close').addEventListener('click', closeModal);
    wrap.addEventListener('click', function (e) { if (e.target === wrap) closeModal(); });
    document.getElementById('vx-sms-send').addEventListener('click', sendCode);
    document.getElementById('vx-sms-submit').addEventListener('click', submit);
    var phone = document.getElementById('vx-sms-phone');
    if (phone) phone.focus();
  }

  function getTarget() {
    var cc = (document.getElementById('vx-sms-cc').value || '').replace(/\D/g, '');
    var ph = (document.getElementById('vx-sms-phone').value || '').replace(/\D/g, '');
    return { cc: cc, phone: ph, target: cc + ph };
  }

  function sendCode() {
    var t = getTarget();
    if (!t.phone || t.phone.length < 6) { msg('请输入正确的手机号'); return; }
    var btn = document.getElementById('vx-sms-send');
    btn.disabled = true;
    btn.textContent = '发送中...';
    fetch('/api/idcode!execute.action?target=' + encodeURIComponent(t.target), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res && res.code === '0') {
          msg('验证码已发送，请查收短信', true);
          var left = 60;
          btn.textContent = left + 's';
          var timer = setInterval(function () {
            left--;
            if (left <= 0) {
              clearInterval(timer);
              btn.disabled = false;
              btn.textContent = '获取验证码';
            } else {
              btn.textContent = left + 's';
            }
          }, 1000);
        } else {
          btn.disabled = false;
          btn.textContent = '获取验证码';
          msg((res && res.msg) || '验证码发送失败，请稍后重试');
        }
      })
      .catch(function () {
        btn.disabled = false;
        btn.textContent = '获取验证码';
        msg('网络异常，请稍后重试');
      });
  }

  function val(id) { var el = document.getElementById(id); return el ? el.value.trim() : ''; }

  function submit() {
    var t = getTarget();
    var code = val('vx-sms-code');
    var pwd = val('vx-sms-pwd');
    var pwd2 = val('vx-sms-pwd2');
    var fund = val('vx-sms-fund');
    var invite = val('vx-sms-invite');
    if (!t.phone || t.phone.length < 6) return msg('请输入正确的手机号');
    if (!code || !/^\d{4,8}$/.test(code)) return msg('请输入短信验证码');
    if (pwd.length < 6 || pwd.length > 12) return msg('登录密码必须 6-12 位');
    if (pwd !== pwd2) return msg('两次输入的登录密码不一致');
    if (!/^\d{6}$/.test(fund)) return msg('资金密码必须是 6 位数字');
    var btn = document.getElementById('vx-sms-submit');
    btn.disabled = true;
    btn.textContent = '注册中...';
    var body = new URLSearchParams();
    body.append('username', t.target);
    body.append('password', pwd);
    body.append('verifcode', code);
    body.append('usercode', invite);
    body.append('safeword', fund);
    body.append('type', '1');
    fetch('/api/localuser!register.action', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (res && res.code === '0') {
        msg('注册成功，正在进入账户设置...', true);
        try {
          var data = res.data || {};
          if (data.token) { localStorage.setItem('spToken', data.token); localStorage.setItem('real_token', data.token); }
          if (data.username) localStorage.setItem('username', data.username);
        } catch (e) {}
        setTimeout(function () { closeModal(); location.hash = '#/idSet'; }, 700);
      } else {
        btn.disabled = false;
        btn.textContent = '注册';
        msg((res && res.msg) || '注册失败，请检查信息');
      }
    }).catch(function () {
      btn.disabled = false;
      btn.textContent = '注册';
      msg('网络异常，请稍后重试');
    });
  }

  function ensureEntry() {
    if (!isRegisterPage()) {
      var old = document.getElementById(MOUNT_ID);
      if (old) old.remove();
      closeModal();
      return;
    }
    if (document.getElementById(MOUNT_ID)) return;
    var target = document.getElementById('wrap_app') || document.querySelector('.register-page') || null;
    if (!target) return;
    addStyle();
    var box = document.createElement('div');
    box.id = MOUNT_ID;
    box.innerHTML = '<button type="button">手机号注册（短信验证码）</button>';
    box.querySelector('button').addEventListener('click', openModal);
    target.insertBefore(box, target.firstChild);
  }

  var timer = setInterval(ensureEntry, 800);
  window.addEventListener('hashchange', function () { setTimeout(ensureEntry, 300); });
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', ensureEntry);
  } else {
    ensureEntry();
  }
})();
