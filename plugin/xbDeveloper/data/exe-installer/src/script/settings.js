(function () {
  var old = document.getElementById('xb-al-settings');
  if (old) {
    old.remove();
  }
  var INIT_USER = __USER__,
    INIT_PASS = __PASS__,
    INIT_AUTO = __AUTOLOGIN__,
    INIT_START = __AUTOSTART__,
    INIT_NOTIFYWIN = __NOTIFYWIN__,
    INIT_THEME = __THEME__,
    INIT_AUTOUPDATE = __AUTOUPDATE__,
    INIT_UPDATE_INTERVAL = __UPDATEINTERVAL__,
    UPDATE_BASE = __UPDATEBASE__,
    INIT_UPDSTATUS = __UPDATESTATUS__,
    APP_VER = __APPVERSION__,
    APP_NAME = __APPNAME__,
    ABOUT_NAME = __ABOUTNAME__,
    ABOUT_URL = __ABOUTURL__;
  var mask = document.createElement('div');
  mask.id = 'xb-al-settings';
  function normHex(v) {
    v = String(v || '').trim();
    if (/^[0-9a-fA-F]{6}$/.test(v)) {
      v = '#' + v;
    }
    if (!/^#[0-9a-fA-F]{6}$/.test(v)) {
      return null;
    }
    return v.toLowerCase();
  }
  function hexRgb(hex) {
    var n = parseInt(hex.slice(1), 16);
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
  }
  function mix(hex, f) {
    var c = hexRgb(hex);
    var out = [];
    for (var i = 0; i < 3; i++) {
      var v = f < 0 ? c[i] * (1 + f) : c[i] + (255 - c[i]) * f;
      out.push(Math.max(0, Math.min(255, Math.round(v))));
    }
    return 'rgb(' + out.join(',') + ')';
  }
  function applyThemeVars(hex) {
    mask.style.setProperty('--xb-accent', hex);
    mask.style.setProperty('--xb-accent-dark', mix(hex, -0.22));
    mask.style.setProperty('--xb-accent-soft', 'rgba(' + hexRgb(hex).join(',') + ',0.12)');
    var prev = mask.querySelector('#xb-s-theme-preview');
    if (prev) {
      prev.style.background = 'linear-gradient(135deg,' + mix(hex, -0.45) + ',' + hex + ')';
      prev.textContent = '预览 · 标题栏主题色 ' + hex;
    }
  }
  var theme = normHex(INIT_THEME) || '#0f6ad6';
  mask.innerHTML = __SETTINGS_HTML__;
  document.documentElement.appendChild(mask);
  var $ = function (s) {
    return mask.querySelector('#' + s);
  };
  $('xb-s-autostart').checked = !!INIT_START;
  $('xb-s-autologin').checked = !!INIT_AUTO;
  $('xb-s-user').value = INIT_USER || '';
  $('xb-s-pass').value = INIT_PASS || '';
  // 软件内通知固定开启，Windows 系统通知作为可选项（默认勾选）
  $('xb-s-notify-app').checked = true;
  $('xb-s-notify-windows').checked = !!INIT_NOTIFYWIN;
  function syncAutoFields() {
    var on = $('xb-s-autologin').checked;
    $('xb-s-login-fields').classList.toggle('off', !on);
  }
  $('xb-s-autologin').onchange = function () {
    syncAutoFields();
    $('xb-s-autoerr').textContent = '';
  };
  syncAutoFields();
  var auSw = $('xb-s-autoupdate');
  auSw.checked = UPDATE_BASE ? !!INIT_AUTOUPDATE : false;
  if (!UPDATE_BASE) {
    auSw.disabled = true;
  }
  var intervalSel = $('xb-s-update-interval');
  if (intervalSel) {
    intervalSel.value = String(INIT_UPDATE_INTERVAL || 10);
    if (!UPDATE_BASE) {
      intervalSel.disabled = true;
    }
  }
  $('xb-s-ver-version').textContent = APP_VER || '-';
  $('xb-s-ver-name').textContent = APP_NAME || '-';
  $('xb-s-ver-base').textContent = UPDATE_BASE || '未配置在线更新地址';
  $('xb-s-ver-aboutname').textContent = ABOUT_NAME || '-';
  (function () {
    var box = $('xb-s-ver-abouturl');
    if (ABOUT_URL) {
      var a = document.createElement('a');
      a.href = ABOUT_URL;
      a.target = '_blank';
      a.rel = 'noopener noreferrer';
      a.textContent = ABOUT_URL;
      box.appendChild(a);
    } else {
      box.textContent = '-';
    }
  })();
  if (!UPDATE_BASE) {
    $('xb-s-checkupdate').disabled = true;
  }
  $('xb-s-updprogtext').textContent = INIT_UPDSTATUS || '';
  function syncThemeUI(hex) {
    theme = hex;
    applyThemeVars(hex);
    $('xb-s-theme-color').value = hex;
    $('xb-s-theme-hex').value = hex;
    var sw = mask.querySelectorAll('.xb-swatch');
    for (var i = 0; i < sw.length; i++) {
      sw[i].classList.toggle(
        'sel',
        sw[i].getAttribute('data-color').toLowerCase() === hex.replace('#', ''),
      );
    }
  }
  syncThemeUI(theme);
  var sw = mask.querySelectorAll('.xb-swatch');
  for (var i = 0; i < sw.length; i++) {
    sw[i].onclick = function () {
      syncThemeUI('#' + this.getAttribute('data-color'));
    };
  }
  $('xb-s-theme-color').oninput = function () {
    var h = normHex(this.value);
    if (h) {
      syncThemeUI(h);
    }
  };
  $('xb-s-theme-hex').onchange = function () {
    var h = normHex(this.value);
    if (h) {
      syncThemeUI(h);
    } else {
      this.value = theme;
    }
  };
  // 关于我们：仅展示构建打包时固化的版权信息（组织名称、组织链接），读取 config.json 中的 about_name / about_url
  (function () {
    var box = $('xb-s-about');
    box.innerHTML = '';
    var rows = [
      ['组织名称', ABOUT_NAME || ''],
      ['组织链接', ABOUT_URL || '', true],
    ];
    var has = false;
    for (var i = 0; i < rows.length; i++) {
      if (rows[i][1]) {
        has = true;
      }
    }
    if (!has) {
      var empty = document.createElement('div');
      empty.className = 'xb-sub';
      empty.textContent = '构建打包时未配置组织名称与组织链接。';
      box.appendChild(empty);
      return;
    }
    for (var i = 0; i < rows.length; i++) {
      var it = document.createElement('div');
      it.className = 'xb-about-item';
      var k = document.createElement('div');
      k.className = 'k';
      k.textContent = rows[i][0];
      var v = document.createElement('div');
      v.className = 'v';
      if (rows[i][2] && rows[i][1]) {
        var a = document.createElement('a');
        a.href = rows[i][1];
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        a.textContent = rows[i][1];
        v.appendChild(a);
      } else {
        v.textContent = rows[i][1] || '-';
      }
      it.appendChild(k);
      it.appendChild(v);
      box.appendChild(it);
    }
  })();
  $('xb-s-checkupdate').onclick = function () {
    if (this.disabled) {
      return;
    }
    this.disabled = true;
    this.textContent = '检查中...';
    var st = $('xb-s-updprogtext');
    st.style.color = '';
    st.textContent = '正在检查更新...';
    var dop = $('xb-s-doupdate');
    if (dop) {
      dop.style.display = 'none';
      dop.disabled = false;
    }
    try {
      window.chrome.webview.postMessage('check_update');
    } catch (e) {}
  };
  var LAST_UPDATE = null;
  $('xb-s-doupdate').onclick = function () {
    var text = $('xb-s-confirm-text');
    if (text) {
      var version = LAST_UPDATE && LAST_UPDATE.version_name ? ' v' + LAST_UPDATE.version_name : '';
      text.textContent =
        '确认将应用更新至' + version + ' 吗？确认后将开始下载并自动安装更新。';
    }
    $('xb-s-confirm').classList.add('on');
  };
  $('xb-s-confirm-cancel').onclick = function () {
    $('xb-s-confirm').classList.remove('on');
  };
  $('xb-s-confirm-ok').onclick = function () {
    $('xb-s-confirm').classList.remove('on');
    var dop = $('xb-s-doupdate');
    if (dop) {
      dop.style.display = 'none';
      dop.disabled = true;
    }
    var st = $('xb-s-updprogtext');
    st.style.color = '';
    st.textContent = '准备下载更新包...';
    $('xb-s-updbar').classList.add('on');
    $('xb-s-updbar').classList.remove('det');
    try {
      window.chrome.webview.postMessage('download_update');
    } catch (e) {}
  };
  window.__xbOnUpdateCheck = function (res) {
    var btn = $('xb-s-checkupdate');
    if (btn) {
      btn.disabled = !UPDATE_BASE;
      btn.textContent = '检查更新';
    }
    var st = $('xb-s-updprogtext');
    if (!st) {
      return;
    }
    if (res && res.error) {
      LAST_UPDATE = null;
      st.style.color = '#dc2626';
      st.textContent = res.error;
      return;
    }
    st.style.color = '';
    if (res && res.has_update) {
      LAST_UPDATE = res;
      var txt = '发现新版本 ' + (res.version_name || '') + (res.content ? '：' + res.content : '');
      st.textContent = txt;
      var dop = $('xb-s-doupdate');
      if (dop) {
        dop.style.display = 'inline-block';
        dop.disabled = false;
      }
    } else {
      LAST_UPDATE = null;
      st.textContent = '当前已是最新版本';
    }
  };
  var tabs = mask.querySelectorAll('.xb-tab');
  for (var i = 0; i < tabs.length; i++) {
    tabs[i].onclick = function () {
      var name = this.getAttribute('data-tab');
      for (var j = 0; j < tabs.length; j++) {
        tabs[j].classList.toggle('active', tabs[j] === this);
      }
      var panes = mask.querySelectorAll('.xb-pane');
      for (var j = 0; j < panes.length; j++) {
        panes[j].classList.toggle('active', panes[j].getAttribute('data-pane') === name);
      }
    };
  }
  function close() {
    mask.remove();
    document.removeEventListener('keydown', onKey);
  }
  function save() {
    var autoOn = $('xb-s-autologin').checked;
    var user = $('xb-s-user')
      .value.replace(/[\r\n]/g, '')
      .trim();
    var pass = $('xb-s-pass').value.replace(/[\r\n]/g, '');
    if (autoOn && !user) {
      $('xb-s-autoerr').textContent = '开启自动登录后请填写登录账号';
      return;
    }
    if (autoOn && !pass) {
      $('xb-s-autoerr').textContent = '开启自动登录后请填写登录密码';
      return;
    }
    // 软件内通知固定开启，仅保存是否同时开启 Windows 系统通知
    var notifyWin = $('xb-s-notify-windows').checked ? '1' : '0';
    var lines = [
      'settings_save',
      'autostart=' + ($('xb-s-autostart').checked ? '1' : '0'),
      'autologin=' + (autoOn ? '1' : '0'),
      'user=' + user,
      'pass=' + pass,
      'notifywin=' + notifyWin,
      'autoupdate=' + (UPDATE_BASE && $('xb-s-autoupdate').checked ? '1' : '0'),
      'interval=' + (intervalSel ? intervalSel.value : '10'),
      'theme=' + theme,
    ];
    try {
      window.chrome.webview.postMessage(lines.join('\n'));
    } catch (e) {}
    close();
  }
  function onKey(e) {
    if (e.key === 'Escape') {
      close();
    }
  }
  $('xb-s-close').onclick = close;
  $('xb-s-cancel').onclick = close;
  $('xb-s-save').onclick = save;
  document.addEventListener('keydown', onKey);
})();
