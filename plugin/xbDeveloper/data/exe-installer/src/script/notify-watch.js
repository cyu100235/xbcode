(function () {
  window.__xbNotifyWindows = __NOTIFYWIN__;
  if (!window.__xbNotifyTimer) {
    window.__xbNotifyTimer = setInterval(function () {
      if (!window.__xbNotifyWindows) {
        return;
      }
      var dialogs = document.querySelectorAll('.xb-reminder-dialog');
      for (var i = 0; i < dialogs.length; i++) {
        var d = dialogs[i];
        var r = d.getBoundingClientRect();
        if (!r || r.width <= 0 || r.height <= 0) {
          continue;
        }
        var titleEl = d.querySelector('.reminder-title');
        var subEl = d.querySelector('.reminder-subtitle');
        var title = titleEl ? titleEl.textContent || '' : '';
        var sub = subEl ? subEl.textContent || '' : '';
        var arr = [];
        var items = d.querySelectorAll('.reminder-list-item, .reminder-item, li');
        for (var j = 0; j < items.length && j < 5; j++) {
          var tx = (items[j].textContent || '').replace(/\s+/g, ' ').trim();
          if (tx) {
            arr.push(tx.slice(0, 60));
          }
        }
        var body = (title + ' ' + sub + ' ' + arr.join('；'))
          .replace(/\s+/g, ' ')
          .trim()
          .slice(0, 180);
        if (!body) {
          body = '您有待办事项需要处理';
        }
        if (d.getAttribute('data-xb-notified') !== body) {
          d.setAttribute('data-xb-notified', body);
          try {
            window.chrome.webview.postMessage('notify_todo\n' + body);
          } catch (e) {}
        }
      }
    }, 600);
  }
})();
