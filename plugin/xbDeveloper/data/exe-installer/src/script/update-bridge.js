(function () {
  window.__xbUpdateProgress = function (res) {
    res = res || {};
    var txts = document.querySelectorAll('.xb-upd-progress-text');
    for (var i = 0; i < txts.length; i++) {
      txts[i].textContent = res.text || '';
      txts[i].style.color = res.error ? '#dc2626' : '';
    }
    var determinate = typeof res.percent === 'number' && res.percent >= 0;
    var bars = document.querySelectorAll('.xb-upd-progress');
    for (var i = 0; i < bars.length; i++) {
      bars[i].classList.toggle('on', !res.done && !res.error);
      bars[i].classList.toggle('det', determinate);
      var fill = bars[i].querySelector('i');
      if (fill) {
        fill.style.width = determinate ? Math.max(0, Math.min(100, res.percent)) + '%' : '';
      }
    }
    if (res.error) {
      var btns = document.querySelectorAll('.xb-upd-action');
      for (var i = 0; i < btns.length; i++) {
        btns[i].disabled = false;
      }
      if (typeof window.__xbOnUpdateError === 'function') {
        window.__xbOnUpdateError();
      }
    }
  };
  window.__xbShowUpdatePrompt = function (info) {
    info = info || {};
    if (!info.version_name) {
      return;
    }
    var old = document.getElementById('xb-al-update');
    if (old) {
      old.remove();
    }
    var mask = document.createElement('div');
    mask.id = 'xb-al-update';
    mask.innerHTML = __UPDATE_HTML__;
    document.documentElement.appendChild(mask);
    var q = function (id) {
      return mask.querySelector('#' + id);
    };
    q('xb-up-ver').textContent = info.version_name || '';
    var content = (info.content || '').trim();
    q('xb-up-content').textContent = content || '发现新版本，建议立即更新以获得最新功能与修复。';
    var closeFn = function () {
      mask.remove();
    };
    var closeBtn = q('xb-up-close');
    var laterBtn = q('xb-up-later');
    var nowBtn = q('xb-up-now');
    var confirmLayer = q('xb-up-confirm');
    var confirmText = q('xb-up-confirm-text');
    var confirmCancel = q('xb-up-confirm-cancel');
    var confirmOk = q('xb-up-confirm-ok');
    var started = false;
    window.__xbOnUpdateError = function () {
      started = false;
      nowBtn.disabled = false;
      closeBtn.disabled = false;
      laterBtn.disabled = false;
      confirmLayer.classList.remove('on');
    };
    closeBtn.onclick = closeFn;
    laterBtn.onclick = closeFn;
    if (info.force_update) {
      closeBtn.style.display = 'none';
      laterBtn.style.display = 'none';
    }
    nowBtn.onclick = function () {
      if (started) {
        return;
      }
      confirmText.textContent =
        '确认将应用更新至 v' + (info.version_name || '') + ' 吗？确认后将开始下载并自动安装更新。';
      confirmLayer.classList.add('on');
    };
    confirmCancel.onclick = function () {
      confirmLayer.classList.remove('on');
    };
    confirmOk.onclick = function () {
      if (started) {
        return;
      }
      started = true;
      confirmLayer.classList.remove('on');
      nowBtn.disabled = true;
      closeBtn.disabled = true;
      laterBtn.disabled = true;
      q('xb-up-bar').classList.add('on');
      q('xb-up-bar').classList.remove('det');
      q('xb-up-note').textContent = '准备下载更新包...';
      try {
        window.chrome.webview.postMessage('download_update');
      } catch (e) {}
    };
  };
})();
