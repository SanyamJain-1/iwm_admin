(function () {
  var POLL_MS = 5000;
  var STORAGE_LAST_ALERT = 'iwm_chat_last_alert_id';
  var baseTitle = document.title;
  var titleFlashTimer = null;
  var lastAlertId = 0;
  var activeThreadId = 0;
  var soundEnabled = true;

  try {
    lastAlertId = parseInt(localStorage.getItem(STORAGE_LAST_ALERT) || '0', 10) || 0;
  } catch (e) {}

  function getCsrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  function playChime() {
    if (!soundEnabled) return;
    try {
      var AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (!AudioCtx) return;
      var ctx = new AudioCtx();
      var osc = ctx.createOscillator();
      var gain = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(880, ctx.currentTime);
      gain.gain.setValueAtTime(0.05, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.18);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + 0.19);
    } catch (e) {}
  }

  function setTitleFlash(unread) {
    if (titleFlashTimer) {
      clearInterval(titleFlashTimer);
      titleFlashTimer = null;
    }
    if (unread <= 0) {
      document.title = baseTitle;
      return;
    }
    var alt = false;
    titleFlashTimer = setInterval(function () {
      if (document.visibilityState === 'visible') {
        document.title = '(' + unread + ') ' + baseTitle;
        return;
      }
      document.title = alt ? baseTitle : '(' + unread + ') New Chat Message';
      alt = !alt;
    }, 1200);
  }

  function showToast(senderName, body, threadId) {
  var container = document.getElementById('iwmChatToastContainer');
  if (!container) {
    container = document.createElement('div');
    container.id = 'iwmChatToastContainer';
    container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
    container.style.zIndex = '1090';
    document.body.appendChild(container);
  }

  var toast = document.createElement('div');
  toast.className = 'toast border-0 shadow';
  toast.setAttribute('role', 'alert');
  toast.setAttribute('aria-live', 'assertive');
  toast.setAttribute('aria-atomic', 'true');
  toast.innerHTML =
    '<div class="toast-header bg-dark text-white">' +
      '<strong class="me-auto">New message from ' + escapeHtml(senderName) + '</strong>' +
      '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>' +
    '</div>' +
    '<div class="toast-body">' + escapeHtml(body || 'Sent an attachment') + '</div>';

  toast.addEventListener('click', function (e) {
    if (e.target.closest('.btn-close')) return;
    window.location.href = 'chat.php?user_id=' + encodeURIComponent(String(threadId));
  });

  toast.addEventListener('hidden.bs.toast', function () {
    if (toast.parentNode) toast.parentNode.removeChild(toast);
  });

  container.appendChild(toast);

  if (window.bootstrap && window.bootstrap.Toast) {
    var instance = new window.bootstrap.Toast(toast, { delay: 6000 });
    instance.show();
  } else {
    toast.classList.add('show');
    setTimeout(function () {
      if (toast.parentNode) toast.parentNode.removeChild(toast);
    }, 6000);
  }
}

  function triggerBrowserNotification(senderName, body, threadId) {
    if (!('Notification' in window)) return;
    if (Notification.permission === 'granted' && document.visibilityState !== 'visible') {
      var n = new Notification('Chat: ' + senderName, {
        body: (body || '').slice(0, 140)
      });
      n.onclick = function () {
        window.focus();
        window.location.href = 'chat.php?user_id=' + encodeURIComponent(String(threadId));
      };
    }
  }

  function escapeHtml(str) {
    var div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
  }

  function applyCounts(data) {
    var total = Number(data.total_unread || 0);
    var badge = document.getElementById('chatUnreadBadge');
    if (badge) {
      badge.textContent = total > 99 ? '99+' : String(total);
      badge.classList.toggle('d-none', total <= 0);
    }

    setTitleFlash(total);

    var threads = data.threads || {};
    document.querySelectorAll('[data-chat-thread-id]').forEach(function (el) {
      var tid = String(el.getAttribute('data-chat-thread-id') || '');
      var info = threads[tid];
      var count = info ? Number(info.unread_count || 0) : 0;
      el.textContent = count > 99 ? '99+' : String(count);
      el.classList.toggle('d-none', count <= 0);
    });

    var alertMsg = data.latest_alert;
    if (alertMsg && Number(alertMsg.id) > lastAlertId) {
      lastAlertId = Number(alertMsg.id);
      try { localStorage.setItem(STORAGE_LAST_ALERT, String(lastAlertId)); } catch (e) {}

      if (Number(alertMsg.sender_id) !== activeThreadId || document.visibilityState !== 'visible') {
        playChime();
        showToast(alertMsg.sender_name || 'User', alertMsg.body || '', alertMsg.sender_id);
        triggerBrowserNotification(alertMsg.sender_name || 'User', alertMsg.body || '', alertMsg.sender_id);
      }
    }
  }

  function poll() {
    fetch('api/chat_notifications.php?since_id=' + encodeURIComponent(String(lastAlertId)), {
      credentials: 'same-origin'
    })
      .then(function (res) { return res.ok ? res.json() : null; })
      .then(function (data) {
        if (data && data.ok) applyCounts(data);
      })
      .catch(function () {});
  }

  function markRead(threadId, lastMessageId) {
    threadId = parseInt(threadId, 10) || 0;
    if (threadId <= 0) return Promise.resolve();
    activeThreadId = threadId;

    return fetch('api/chat_mark_read.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': getCsrfToken()
      },
      body: JSON.stringify({
        csrf_token: getCsrfToken(),
        thread_id: threadId,
        last_message_id: parseInt(lastMessageId || 0, 10) || 0
      })
    })
      .then(function (res) { return res.json(); })
      .then(function () { poll(); })
      .catch(function () {});
  }

  function requestPermissionOnce() {
    if ('Notification' in window && Notification.permission === 'default') {
      Notification.requestPermission().catch(function () {});
    }
  }

  window.iwmChatNotify = {
    poll: poll,
    markRead: markRead,
    setActiveThread: function (threadId) { activeThreadId = parseInt(threadId, 10) || 0; },
    requestPermission: requestPermissionOnce,
    setSoundEnabled: function (enabled) { soundEnabled = Boolean(enabled); }
  };

  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') {
      poll();
      if (activeThreadId > 0) {
        markRead(activeThreadId, 0);
      }
    }
  });

  document.addEventListener('click', requestPermissionOnce, { once: true });

  poll();
  setInterval(poll, POLL_MS);
})();