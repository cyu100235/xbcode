(function () {
  var CREDS = { u: __USER__, p: __PASS__ };
  if (!CREDS.u) {
    return;
  }
  var S = window.__xbAutoLoginState;
  if (!S) {
    S = window.__xbAutoLoginState = {
      loginHandled: false,
      submitting: false,
      ticks: 0,
      stableKey: '',
      stableAt: 0,
    };
  }
  function isLoginRoute() {
    var h = location.hash || '';
    if (/\/login(\b|\/|\?|$)/i.test(h)) {
      return true;
    }
    if (/\/login\/?$/i.test(location.pathname || '')) {
      return true;
    }
    return false;
  }
  function loginInputs() {
    var forms = document.querySelectorAll('form');
    for (var i = 0; i < forms.length; i++) {
      var f = forms[i];
      if (f.closest && f.closest('#xb-al-settings')) {
        continue;
      }
      var ins = f.querySelectorAll('input');
      var u = null,
        p = null,
        c = null;
      for (var j = 0; j < ins.length; j++) {
        var el = ins[j];
        var t = (el.getAttribute('type') || 'text').toLowerCase();
        var ph =
          (el.getAttribute('placeholder') || '') +
          ' ' +
          (el.getAttribute('name') || '') +
          ' ' +
          (el.getAttribute('id') || '');
        if (t === 'password' && !p) {
          p = el;
        } else if (
          (t === 'text' || t === 'email' || t === 'tel' || t === '') &&
          /验证码|captcha|vcode/i.test(ph)
        ) {
          c = el;
        } else if ((t === 'text' || t === 'email' || t === 'tel' || t === '') && !u) {
          u = el;
        }
      }
      if (u && p) {
        return { form: f, u: u, p: p, c: c || f.querySelector('.captcha-wrapper input') };
      }
    }
    return null;
  }
  function setVal(el, val) {
    try {
      var d = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value');
      if (d && d.set) {
        d.set.call(el, val);
      } else {
        el.value = val;
      }
    } catch (e) {
      el.value = val;
    }
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }
  function hasCaptcha(ins) {
    if (ins.c) {
      return true;
    }
    if (ins.form.querySelector('.captcha-wrapper, .captcha-box')) {
      return true;
    }
    var imgs = ins.form.querySelectorAll('img, canvas');
    for (var i = 0; i < imgs.length; i++) {
      var s = imgs[i].getAttribute('src') || '';
      if (/captcha|vcode/i.test(s)) {
        return true;
      }
    }
    var texts = ins.form.querySelectorAll('input');
    var nonPass = 0;
    for (var k = 0; k < texts.length; k++) {
      var t = (texts[k].getAttribute('type') || 'text').toLowerCase();
      if (t === 'text' || t === '') {
        nonPass++;
      }
    }
    return nonPass >= 2;
  }
  function fetchCaptcha(cb) {
    // 同源后台接口：账号密码校验通过后返回当前会话验证码文本
    fetch('/app/xbDeveloper/admin/AutoLogin/captcha', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ username: CREDS.u, password: CREDS.p }),
    })
      .then(function (r) {
        // 接口不存在或异常时会返回 HTML 错误页，先按文本读取再尝试解析 JSON
        return r.text().then(function (text) {
          var json = null;
          try {
            json = JSON.parse(text);
          } catch (e) {}
          return { http: r.status, ok: r.ok, json: json };
        });
      })
      .then(function (res) {
        var json = res.json;
        var code =
          json && json.status === 0 && json.data && json.data.captcha
            ? String(json.data.captcha)
            : '';
        if (cb) {
          cb(code, res);
        }
      })
      .catch(function () {
        if (cb) {
          cb('', null);
        }
      });
  }
  function waitCaptchaInput(cb) {
    // 验证码输入框可能晚于接口返回渲染，限时轮询等待后再填入
    var startAt = Date.now();
    function check() {
      var cur = loginInputs();
      if (cur && cur.c) {
        cb(cur);
        return;
      }
      if (Date.now() - startAt >= 5000) {
        cb(null);
        return;
      }
      setTimeout(check, 250);
    }
    check();
  }
  function submitLogin(ins) {
    if (S.submitting) {
      return;
    }
    S.submitting = true;
    try {
      sessionStorage.setItem('xb_auto_login_in_app', '1');
    } catch (e) {}
    setTimeout(function () {
      try {
        var btn =
          ins.form.querySelector('button[type="submit"]') || ins.form.querySelector('button');
        if (btn) {
          btn.click();
        } else {
          ins.form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        }
      } catch (e) {}
    }, 350);
  }
  function fillAndMaybeSubmit() {
    var ins = loginInputs();
    if (!ins || S.loginHandled) {
      return;
    }
    S.loginHandled = true;
    var inApp = false;
    try {
      inApp = sessionStorage.getItem('xb_auto_login_in_app') === '1';
    } catch (e) {}
    setVal(ins.u, CREDS.u);
    setVal(ins.p, CREDS.p);
    if (!hasCaptcha(ins)) {
      if (!inApp) {
        submitLogin(ins);
      }
      return;
    }
    // 开启验证码：自动获取当前会话验证码并填写；主动退出场景只填充不提交
    var tries = 0;
    function tryFetch() {
      tries++;
      fetchCaptcha(function (code, res) {
        if (code) {
          waitCaptchaInput(function (cur) {
            if (!cur) {
              return;
            }
            setVal(cur.c, code);
            if (!inApp) {
              submitLogin(cur);
            }
          });
          return;
        }
        var json = res && res.json;
        // 仅当接口正常返回但会话验证码尚未写入时重试；接口缺失（404/HTML）或校验失败直接停止
        if (json && json.status === 0 && tries < 8) {
          setTimeout(tryFetch, 300);
          return;
        }
        if (!json && !S.captchaWarned) {
          S.captchaWarned = true;
          try {
            console.warn('[自动登录] 验证码接口不可用，无法自动填写验证码');
          } catch (e) {}
        }
      });
    }
    setTimeout(tryFetch, 250);
  }
  function tick() {
    S.ticks++;
    var ins = loginInputs();
    var onLogin = isLoginRoute() || !!ins;
    if (onLogin) {
      if (ins) {
        // 等待登录表单结构稳定（站点信息与验证码控件可能异步渲染），避免在验证码出现前误提交
        var key = ins.form.querySelectorAll('input').length + ':' + (hasCaptcha(ins) ? '1' : '0');
        if (S.stableKey !== key) {
          S.stableKey = key;
          S.stableAt = Date.now();
          return;
        }
        if (Date.now() - S.stableAt < 500) {
          return;
        }
        fillAndMaybeSubmit();
      }
      return;
    }
    if (!ins) {
      // 已离开登录页：重置本次登录页处理状态；确认处于已登录应用内后标记主动退出依据
      S.loginHandled = false;
      S.submitting = false;
      S.stableKey = '';
      S.stableAt = 0;
      var h = location.hash || '';
      var inAppRoute = /^#\//.test(h) && !/\/login(\b|\/|\?|$)/i.test(h);
      if (inAppRoute || S.ticks >= 8) {
        try {
          sessionStorage.setItem('xb_auto_login_in_app', '1');
        } catch (e) {}
      }
    }
  }
  window.addEventListener('hashchange', function () {
    setTimeout(tick, 200);
    setTimeout(tick, 600);
  });
  setInterval(tick, 450);
  tick();
})();
