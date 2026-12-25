<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

require_once __DIR__ . '/config/db.php';

$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

$meStmt = $pdo->prepare('SELECT id, username, role FROM users WHERE id = :id LIMIT 1');
$meStmt->execute([':id' => $currentUserId]);
$currentUser = $meStmt->fetch(PDO::FETCH_ASSOC);

if (!$currentUser) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$currentUsername = trim((string) ($currentUser['username'] ?? ''));
if ($currentUsername === '') {
    $currentUsername = 'User #' . $currentUserId;
}
$currentRole = (string) ($currentUser['role'] ?? 'support');

$usersStmt = $pdo->prepare(
    'SELECT id, username, role
     FROM users
     WHERE id <> :current_id
     ORDER BY username ASC, id ASC'
);
$usersStmt->execute([':current_id' => $currentUserId]);
$peerUsers = $usersStmt->fetchAll(PDO::FETCH_ASSOC);

$unreadStmt = $pdo->prepare(
    'SELECT sender_id, COUNT(*) AS unread_count
     FROM chat_messages
     WHERE recipient_id = :recipient_id AND read_at IS NULL
     GROUP BY sender_id'
);
$unreadStmt->execute([':recipient_id' => $currentUserId]);
$initialUnread = [];
foreach ($unreadStmt->fetchAll(PDO::FETCH_ASSOC) as $uRow) {
    $initialUnread[(int) $uRow['sender_id']] = (int) $uRow['unread_count'];
}

$pageTitle = 'Direct Chat — IWM Admin';
require_once __DIR__ . '/includes/header.php';
?>
<style>
  body {
    background-color: #f8f9fa;
  }
  .chat-card {
    height: calc(100vh - 140px);
    min-height: 500px;
  }
  .peer-list-wrap {
    max-height: calc(100vh - 245px);
    overflow-y: auto;
  }
  .user-item.active {
    background-color: #0d6efd;
    border-color: #0d6efd;
    color: #fff;
  }
  .user-item.active .text-muted {
    color: rgba(255, 255, 255, 0.8) !important;
  }
  .message-feed {
    flex: 1 1 auto;
    overflow-y: auto;
    background-color: #ffffff;
  }
  .date-divider {
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0.9rem 0;
  }
  .date-divider span {
    font-size: 0.75rem;
    font-weight: 600;
    color: #495057;
    background-color: #f1f3f5;
    border: 1px solid #dee2e6;
    padding: 0.2rem 0.7rem;
    border-radius: 999px;
  }
  .msg-row {
    display: flex;
    margin-bottom: 0.65rem;
  }
  .msg-row.outgoing {
    justify-content: flex-end;
  }
  .msg-row.incoming {
    justify-content: flex-start;
  }
  .msg-bubble {
    max-width: 72%;
    padding: 0.55rem 0.8rem;
    border-radius: 0.65rem;
    word-break: break-word;
  }
  .msg-row.outgoing .msg-bubble {
    background-color: #0d6efd;
    color: #ffffff;
  }
  .msg-row.incoming .msg-bubble {
    background-color: #e9ecef;
    color: #212529;
  }
  .msg-row.outgoing a {
    color: #ffffff;
  }
  .msg-meta {
    font-size: 0.72rem;
    opacity: 0.8;
    margin-top: 0.25rem;
  }
  .typing-active {
    color: #198754 !important;
    font-weight: 600;
  }
  .composer-wrap {
    position: relative;
  }
  .emoji-popover {
    position: absolute;
    bottom: 100%;
    left: 1rem;
    margin-bottom: 0.5rem;
    z-index: 1050;
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
    border-radius: 0.5rem;
    background: #fff;
  }
</style>

<div id="chatAlert" class="alert alert-danger d-none py-2" role="alert"></div>

<div class="card shadow-sm chat-card">
  <div class="row g-0 h-100">
    <div class="col-md-4 col-lg-3 border-end d-flex flex-column h-100">
      <div class="p-3 border-bottom bg-light">
        <div class="fw-semibold"><?= htmlspecialchars($currentUsername, ENT_QUOTES, 'UTF-8') ?></div>
        <small class="text-muted text-capitalize">Role: <?= htmlspecialchars($currentRole, ENT_QUOTES, 'UTF-8') ?></small>
        <input
          type="search"
          id="peerSearch"
          class="form-control form-control-sm mt-2"
          placeholder="Search user by username or role..."
        >
      </div>

      <div class="list-group list-group-flush peer-list-wrap" id="peerList">
        <?php if (empty($peerUsers)): ?>
          <div class="p-3 text-muted small">No other users available for chat.</div>
        <?php else: ?>
          <?php foreach ($peerUsers as $peer): ?>
            <?php
              $peerId = (int) $peer['id'];
              $peerName = trim((string) ($peer['username'] ?? ''));
              if ($peerName === '') {
                  $peerName = 'User #' . $peerId;
              }
              $peerRole = (string) ($peer['role'] ?? 'support');
              $unreadCount = (int) ($initialUnread[$peerId] ?? 0);
            ?>
            <button
              type="button"
              class="list-group-item list-group-item-action user-item d-flex justify-content-between align-items-center"
              data-peer-id="<?= $peerId ?>"
              data-peer-name="<?= htmlspecialchars($peerName, ENT_QUOTES, 'UTF-8') ?>"
              data-peer-role="<?= htmlspecialchars($peerRole, ENT_QUOTES, 'UTF-8') ?>"
            >
              <div>
                <div class="fw-semibold"><?= htmlspecialchars($peerName, ENT_QUOTES, 'UTF-8') ?></div>
                <small class="text-muted text-capitalize"><?= htmlspecialchars($peerRole, ENT_QUOTES, 'UTF-8') ?></small>
              </div>
              <span
                class="badge rounded-pill text-bg-primary unread-badge <?= $unreadCount > 0 ? '' : 'd-none' ?>"
                data-unread-for="<?= $peerId ?>"
              ><?= $unreadCount ?></span>
            </button>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-md-8 col-lg-9 d-flex flex-column h-100">
      <div class="p-3 border-bottom bg-light d-flex justify-content-between align-items-center">
        <div>
          <h2 class="h6 mb-0" id="activePeerName">Select a user to start chatting</h2>
          <small class="text-muted" id="activePeerRole"></small>
        </div>
        <span class="badge text-bg-secondary d-none" id="threadStatusBadge">Connected</span>
      </div>

      <div class="p-3 message-feed" id="messageFeed">
        <div class="text-muted text-center mt-5 small" id="emptyStateHint">
          Choose a user from the left panel to load your 1-to-1 conversation.
        </div>
      </div>

      <div class="composer-wrap border-top bg-light">
        <div id="emojiPopover" class="emoji-popover d-none">
          <emoji-picker id="emojiPickerEl"></emoji-picker>
        </div>

        <div id="attachmentPreview" class="px-3 pt-2 d-none d-flex justify-content-between align-items-center small">
          <span class="text-truncate" id="attachmentPreviewName"></span>
          <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-2" id="clearAttachmentBtn">Remove</button>
        </div>

        <form id="chatSendForm" class="p-3 d-flex gap-2 align-items-center" enctype="multipart/form-data">
          <input
            type="file"
            id="attachmentInput"
            class="d-none"
            accept="image/*,video/*,.pdf,.txt,.zip,.docx,.xlsx"
          >
          <button
            type="button"
            class="btn btn-outline-secondary"
            id="attachBtn"
            title="Attach photo, video, or file"
            disabled
          >📎</button>
          <button
            type="button"
            class="btn btn-outline-secondary"
            id="emojiBtn"
            title="Insert emoji"
            disabled
          >😊</button>
          <input
            type="text"
            id="messageInput"
            class="form-control"
            placeholder="Type a message and press Enter..."
            autocomplete="off"
            disabled
          >
          <button type="submit" class="btn btn-primary px-4" id="sendBtn" disabled>Send</button>
        </form>
      </div>
    </div>
  </div>
</div>
</main>

<script src="assets/js/chat_notifications.js?v=2"></script>
<script type="module" src="https://cdn.jsdelivr.net/npm/emoji-picker-element@^1/index.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  (function () {
    const currentUserId = <?= $currentUserId ?>;
    const peerListEl = document.getElementById('peerList');
    const peerSearchEl = document.getElementById('peerSearch');
    const activePeerNameEl = document.getElementById('activePeerName');
    const activePeerRoleEl = document.getElementById('activePeerRole');
    const threadStatusBadgeEl = document.getElementById('threadStatusBadge');
    const messageFeedEl = document.getElementById('messageFeed');
    const chatSendFormEl = document.getElementById('chatSendForm');
    const messageInputEl = document.getElementById('messageInput');
    const sendBtnEl = document.getElementById('sendBtn');
    const attachBtnEl = document.getElementById('attachBtn');
    const attachmentInputEl = document.getElementById('attachmentInput');
    const attachmentPreviewEl = document.getElementById('attachmentPreview');
    const attachmentPreviewNameEl = document.getElementById('attachmentPreviewName');
    const clearAttachmentBtnEl = document.getElementById('clearAttachmentBtn');
    const emojiBtnEl = document.getElementById('emojiBtn');
    const emojiPopoverEl = document.getElementById('emojiPopover');
    const emojiPickerEl = document.getElementById('emojiPickerEl');
    const chatAlertEl = document.getElementById('chatAlert');

    let activePeerId = 0;
    let activePeerName = '';
    let activePeerRole = '';
    let activeThreadId = 0;
    let lastMessageId = 0;
    let oldestMessageId = null;
    let hasMoreOlder = false;
    let isLoadingOlder = false;
    let lastTypingSentAt = 0;
    let typingStopTimer = null;
    const messagesById = new Map();

    function showError(msg) {
      chatAlertEl.textContent = msg;
      chatAlertEl.classList.remove('d-none');
    }

    function clearError() {
      chatAlertEl.textContent = '';
      chatAlertEl.classList.add('d-none');
    }

    function setPeerTypingDisplay(isTyping) {
      if (!activePeerId) {
        activePeerRoleEl.textContent = '';
        activePeerRoleEl.classList.remove('typing-active');
        return;
      }
      if (isTyping) {
        activePeerRoleEl.textContent = activePeerName + ' is typing';
        activePeerRoleEl.classList.add('typing-active');
        activePeerRoleEl.classList.remove('text-capitalize');
      } else {
        activePeerRoleEl.textContent = activePeerRole;
        activePeerRoleEl.classList.remove('typing-active');
        activePeerRoleEl.classList.add('text-capitalize');
      }
    }

    function syncUnreadBadges(unreadCounts) {
      const map = (unreadCounts && typeof unreadCounts === 'object') ? unreadCounts : {};
      peerListEl.querySelectorAll('.unread-badge').forEach(function (badge) {
        const peerId = Number(badge.dataset.unreadFor || 0);
        const count = (peerId === activePeerId) ? 0 : Number(map[peerId] || map[String(peerId)] || 0);
        if (count > 0) {
          badge.textContent = String(count);
          badge.classList.remove('d-none');
        } else {
          badge.textContent = '0';
          badge.classList.add('d-none');
        }
      });
    }

    function clearPeerUnreadBadge(peerId) {
      const badge = peerListEl.querySelector('.unread-badge[data-unread-for="' + Number(peerId) + '"]');
      if (badge) {
        badge.textContent = '0';
        badge.classList.add('d-none');
      }
    }

    async function sendTypingState(isTyping) {
      if (!activeThreadId) return;
      try {
        await fetch('api/chat/typing.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            thread_id: activeThreadId,
            typing: Boolean(isTyping)
          })
        });
      } catch (err) {
        // Ignore transient typing error
      }
    }

    function parseDateKey(createdAt) {
      const raw = String(createdAt || '').trim();
      const match = raw.match(/^(\d{4}-\d{2}-\d{2})/);
      if (match) return match[1];
      const d = new Date(raw.replace(' ', 'T'));
      if (!Number.isNaN(d.getTime())) {
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
      }
      return 'unknown';
    }

    function formatDateHeading(dateKey) {
      if (dateKey === 'unknown') return 'Messages';
      const parts = dateKey.split('-').map(Number);
      if (parts.length !== 3) return dateKey;
      const target = new Date(parts[0], parts[1] - 1, parts[2]);
      const now = new Date();
      const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
      const yesterday = new Date(today);
      yesterday.setDate(today.getDate() - 1);

      if (target.getTime() === today.getTime()) return 'Today';
      if (target.getTime() === yesterday.getTime()) return 'Yesterday';

      return target.toLocaleDateString('en-IN', {
        day: '2-digit',
        month: 'short',
        year: 'numeric'
      });
    }

    function createMessageElement(msg) {
      const isOutgoing = Number(msg.sender_id) === currentUserId;
      const rowDiv = document.createElement('div');
      rowDiv.className = 'msg-row ' + (isOutgoing ? 'outgoing' : 'incoming');

      const bubbleDiv = document.createElement('div');
      bubbleDiv.className = 'msg-bubble';

      const textVal = String(msg.body ?? msg.message ?? '');
      if (textVal !== '') {
        const textDiv = document.createElement('div');
        textDiv.textContent = textVal;
        bubbleDiv.appendChild(textDiv);
      }

      if (msg.attachment_path) {
        const attPath = String(msg.attachment_path);
        const attType = String(msg.attachment_type || 'file');
        const attName = String(msg.attachment_name || 'Attachment');

        if (attType === 'image') {
          const img = document.createElement('img');
          img.src = attPath;
          img.alt = attName;
          img.className = 'img-fluid rounded mt-1 d-block';
          img.style.maxHeight = '240px';
          bubbleDiv.appendChild(img);
        } else if (attType === 'video') {
          const video = document.createElement('video');
          video.src = attPath;
          video.controls = true;
          video.className = 'rounded mt-1 d-block';
          video.style.maxWidth = '100%';
          video.style.maxHeight = '240px';
          bubbleDiv.appendChild(video);
        } else {
          const link = document.createElement('a');
          link.href = attPath;
          link.textContent = '📎 ' + attName;
          link.target = '_blank';
          link.rel = 'noopener noreferrer';
          link.className = 'd-inline-block mt-1 small text-decoration-underline';
          bubbleDiv.appendChild(link);
        }
      }

      const metaDiv = document.createElement('div');
      metaDiv.className = 'msg-meta';
      metaDiv.textContent = String(msg.created_at ?? '');

      bubbleDiv.appendChild(metaDiv);
      rowDiv.appendChild(bubbleDiv);
      return rowDiv;
    }

    function renderGroupedFeed(options = {}) {
      const preserveScrollOffset = Boolean(options.preserveScrollOffset);
      const scrollToBottom = Boolean(options.scrollToBottom);
      const prevScrollHeight = messageFeedEl.scrollHeight;
      const prevScrollTop = messageFeedEl.scrollTop;

      const sorted = Array.from(messagesById.values()).sort((a, b) => Number(a.id || 0) - Number(b.id || 0));
      messageFeedEl.innerHTML = '';

      if (hasMoreOlder && oldestMessageId) {
        const loadWrap = document.createElement('div');
        loadWrap.className = 'text-center mb-3';
        const loadBtn = document.createElement('button');
        loadBtn.type = 'button';
        loadBtn.id = 'loadOlderBtn';
        loadBtn.className = 'btn btn-sm btn-outline-secondary';
        loadBtn.disabled = isLoadingOlder;
        loadBtn.textContent = isLoadingOlder ? 'Loading previous 100...' : 'Load previous 100 messages';
        loadBtn.addEventListener('click', function () {
          loadOlderMessages();
        });
        loadWrap.appendChild(loadBtn);
        messageFeedEl.appendChild(loadWrap);
      }

      if (sorted.length === 0) {
        const emptyEl = document.createElement('div');
        emptyEl.className = 'text-muted text-center mt-5 small';
        emptyEl.id = 'emptyStateHint';
        emptyEl.textContent = 'No messages yet. Say hello below.';
        messageFeedEl.appendChild(emptyEl);
        return;
      }

      let currentGroupKey = null;
      sorted.forEach((msg) => {
        const msgId = Number(msg.id || 0);
        if (msgId > lastMessageId) {
          lastMessageId = msgId;
        }
        if (oldestMessageId === null || (msgId > 0 && msgId < oldestMessageId)) {
          oldestMessageId = msgId;
        }

        const groupKey = parseDateKey(msg.created_at);
        if (groupKey !== currentGroupKey) {
          currentGroupKey = groupKey;
          const divider = document.createElement('div');
          divider.className = 'date-divider';
          const pill = document.createElement('span');
          pill.textContent = formatDateHeading(groupKey);
          divider.appendChild(pill);
          messageFeedEl.appendChild(divider);
        }

        messageFeedEl.appendChild(createMessageElement(msg));
      });

      if (preserveScrollOffset) {
        messageFeedEl.scrollTop = Math.max(0, messageFeedEl.scrollHeight - prevScrollHeight + prevScrollTop);
      } else if (scrollToBottom) {
        messageFeedEl.scrollTop = messageFeedEl.scrollHeight;
      }
    }

    function upsertMessages(list, options = {}) {
      if (!Array.isArray(list) || list.length === 0) {
        return false;
      }
      let addedOrUpdated = false;
      list.forEach((msg) => {
        const msgId = Number(msg.id || 0);
        const key = msgId > 0 ? msgId : ('tmp-' + Math.random());
        messagesById.set(key, msg);
        addedOrUpdated = true;
      });
      if (addedOrUpdated) {
        renderGroupedFeed(options);
      }
      return addedOrUpdated;
    }

    async function loadInitialMessages() {
      if (!activeThreadId) return;
      const res = await fetch(
        'api/chat/messages.php?thread_id=' + encodeURIComponent(String(activeThreadId)),
        { cache: 'no-store' }
      );
      const data = await res.json();
      if (!res.ok || data.ok === false) {
        showError(data.message || 'Failed to load messages.');
        return;
      }
      hasMoreOlder = Boolean(data.has_more);
      oldestMessageId = data.oldest_id !== null && data.oldest_id !== undefined ? Number(data.oldest_id) : null;
      const list = Array.isArray(data.messages) ? data.messages : [];
      list.forEach((m) => {
        if (Number(m.id || 0) > 0) {
          messagesById.set(Number(m.id), m);
        }
      });
      renderGroupedFeed({ scrollToBottom: true });
      if (window.iwmChatNotify && activePeerId > 0) {
        window.iwmChatNotify.markRead(activePeerId, lastMessageId);
      }
      setPeerTypingDisplay(Boolean(data.peer_typing));
      if (data.unread_counts) {
        syncUnreadBadges(data.unread_counts);
      }
    }

    async function loadOlderMessages() {
      if (!activeThreadId || !hasMoreOlder || !oldestMessageId || isLoadingOlder) {
        return;
      }
      isLoadingOlder = true;
      renderGroupedFeed({ preserveScrollOffset: true });
      try {
        const url = 'api/chat/messages.php?thread_id=' +
          encodeURIComponent(String(activeThreadId)) +
          '&before_id=' +
          encodeURIComponent(String(oldestMessageId));
        const res = await fetch(url, { cache: 'no-store' });
        const data = await res.json();
        if (!res.ok || data.ok === false) {
          showError(data.message || 'Failed to load previous messages.');
          return;
        }
        hasMoreOlder = Boolean(data.has_more);
        if (data.oldest_id !== null && data.oldest_id !== undefined) {
          oldestMessageId = Number(data.oldest_id);
        }
        const list = Array.isArray(data.messages) ? data.messages : [];
        upsertMessages(list, { preserveScrollOffset: true });
      } catch (err) {
        // Ignore transient error; user can retry
      } finally {
        isLoadingOlder = false;
        renderGroupedFeed({ preserveScrollOffset: true });
      }
    }

    messageFeedEl.addEventListener('scroll', function () {
      if (hasMoreOlder && !isLoadingOlder && messageFeedEl.scrollTop <= 40) {
        loadOlderMessages();
      }
    });

    const ChatPoller = {
      timerId: null,
      isFetching: false,
      intervalMs: 2000,

      start() {
        this.stop();
        this.timerId = window.setInterval(() => {
          if (document.visibilityState === 'hidden') {
            return;
          }
          this.pollOnce();
        }, this.intervalMs);
      },

      stop() {
        if (this.timerId !== null) {
          window.clearInterval(this.timerId);
          this.timerId = null;
        }
      },

      async pollOnce() {
        if (!activeThreadId || this.isFetching || isLoadingOlder) {
          return;
        }
        this.isFetching = true;
        try {
          const url = 'api/chat/messages.php?thread_id=' +
            encodeURIComponent(String(activeThreadId)) +
            '&after_id=' +
            encodeURIComponent(String(lastMessageId));

          const res = await fetch(url, { cache: 'no-store' });
          const data = await res.json();
          if (!res.ok || data.ok === false) {
            return;
          }
          const list = Array.isArray(data.messages) ? data.messages : [];
          const nearBottom = (messageFeedEl.scrollHeight - messageFeedEl.scrollTop - messageFeedEl.clientHeight) < 120;
          const hadNew = upsertMessages(list, { scrollToBottom: nearBottom });
          if (hadNew && nearBottom) {
            messageFeedEl.scrollTop = messageFeedEl.scrollHeight;
          }
          setPeerTypingDisplay(Boolean(data.peer_typing));
          if (data.unread_counts) {
            syncUnreadBadges(data.unread_counts);
          }
        } catch (err) {
          // Transient polling error ignored; next interval retries
        } finally {
          this.isFetching = false;
        }
      }
    };

    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'visible' && activeThreadId) {
        ChatPoller.pollOnce();
      }
    });

    messageInputEl.addEventListener('input', function () {
      if (!activeThreadId) return;
      const now = Date.now();
      if (now - lastTypingSentAt >= 1500) {
        lastTypingSentAt = now;
        sendTypingState(true);
      }
      window.clearTimeout(typingStopTimer);
      typingStopTimer = window.setTimeout(function () {
        lastTypingSentAt = 0;
        sendTypingState(false);
      }, 2500);
    });

    messageInputEl.addEventListener('blur', function () {
      window.clearTimeout(typingStopTimer);
      lastTypingSentAt = 0;
      sendTypingState(false);
    });

    emojiBtnEl.addEventListener('click', function (e) {
      e.stopPropagation();
      if (emojiBtnEl.disabled) return;
      emojiPopoverEl.classList.toggle('d-none');
    });

    emojiPickerEl.addEventListener('emoji-click', function (event) {
      const emoji = event.detail?.unicode || '';
      if (!emoji) return;
      const start = messageInputEl.selectionStart ?? messageInputEl.value.length;
      const end = messageInputEl.selectionEnd ?? messageInputEl.value.length;
      const current = messageInputEl.value;
      messageInputEl.value = current.slice(0, start) + emoji + current.slice(end);
      const nextPos = start + emoji.length;
      messageInputEl.focus();
      messageInputEl.setSelectionRange(nextPos, nextPos);
      messageInputEl.dispatchEvent(new Event('input'));
    });

    document.addEventListener('click', function (e) {
      if (!emojiPopoverEl.classList.contains('d-none') &&
          !emojiPopoverEl.contains(e.target) &&
          e.target !== emojiBtnEl) {
        emojiPopoverEl.classList.add('d-none');
      }
    });

    attachBtnEl.addEventListener('click', function () {
      if (!attachBtnEl.disabled) {
        attachmentInputEl.click();
      }
    });

    attachmentInputEl.addEventListener('change', function () {
      const file = attachmentInputEl.files && attachmentInputEl.files[0];
      if (!file) {
        attachmentPreviewEl.classList.add('d-none');
        attachmentPreviewNameEl.textContent = '';
        return;
      }
      attachmentPreviewNameEl.textContent = 'Selected: ' + file.name + ' (' + Math.ceil(file.size / 1024) + ' KB)';
      attachmentPreviewEl.classList.remove('d-none');
    });

    clearAttachmentBtnEl.addEventListener('click', function () {
      attachmentInputEl.value = '';
      attachmentPreviewEl.classList.add('d-none');
      attachmentPreviewNameEl.textContent = '';
    });

    peerSearchEl.addEventListener('input', function () {
      const query = peerSearchEl.value.trim().toLowerCase();
      peerListEl.querySelectorAll('.user-item').forEach(function (btn) {
        const text = btn.textContent.toLowerCase();
        btn.classList.toggle('d-none', query !== '' && !text.includes(query));
      });
    });

    peerListEl.addEventListener('click', async function (event) {
      const btn = event.target.closest('.user-item');
      if (!btn) return;

      if (activeThreadId) {
        sendTypingState(false);
      }

      clearError();
      emojiPopoverEl.classList.add('d-none');
      peerListEl.querySelectorAll('.user-item').forEach(function (el) {
        el.classList.remove('active');
      });
      btn.classList.add('active');

      activePeerId = Number(btn.dataset.peerId || 0);
      activePeerName = btn.dataset.peerName || ('User #' + activePeerId);
      activePeerRole = btn.dataset.peerRole || 'support';

      clearPeerUnreadBadge(activePeerId);

      if (window.iwmChatNotify) {
        window.iwmChatNotify.setActiveThread(activePeerId);
        window.iwmChatNotify.markRead(activePeerId, 0);
      }

      activePeerNameEl.textContent = activePeerName;
      setPeerTypingDisplay(false);
      threadStatusBadgeEl.classList.remove('d-none');

      activeThreadId = 0;
      lastMessageId = 0;
      oldestMessageId = null;
      hasMoreOlder = false;
      isLoadingOlder = false;
      messagesById.clear();
      messageFeedEl.innerHTML = '<div class="text-muted text-center mt-5 small">Loading conversation...</div>';
      messageInputEl.disabled = true;
      sendBtnEl.disabled = true;
      attachBtnEl.disabled = true;
      emojiBtnEl.disabled = true;

      try {
        const threadRes = await fetch(
          'api/chat/threads.php?peer_id=' + encodeURIComponent(String(activePeerId)),
          { cache: 'no-store' }
        );
        const threadData = await threadRes.json();

        if (!threadRes.ok || !threadData.ok || !threadData.thread_id) {
          showError(threadData.message || 'Unable to open conversation thread.');
          messageFeedEl.innerHTML = '<div class="text-danger text-center mt-5 small">Failed to open thread.</div>';
          return;
        }

        activeThreadId = Number(threadData.thread_id);
        messageInputEl.disabled = false;
        sendBtnEl.disabled = false;
        attachBtnEl.disabled = false;
        emojiBtnEl.disabled = false;
        messageInputEl.focus();

        await loadInitialMessages();
        ChatPoller.start();
      } catch (err) {
        showError('Network error while loading thread.');
      }
    });

    chatSendFormEl.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (!activePeerId || !activeThreadId) return;

      const text = messageInputEl.value.trim();
      const file = attachmentInputEl.files && attachmentInputEl.files[0];
      if (text === '' && !file) return;

      clearError();
      emojiPopoverEl.classList.add('d-none');
      window.clearTimeout(typingStopTimer);
      lastTypingSentAt = 0;

      messageInputEl.disabled = true;
      sendBtnEl.disabled = true;
      attachBtnEl.disabled = true;
      emojiBtnEl.disabled = true;

      try {
        const formData = new FormData();
        formData.append('thread_id', String(activeThreadId));
        formData.append('peer_id', String(activePeerId));
        formData.append('message', text);
        if (file) {
          formData.append('attachment', file);
        }

        const res = await fetch('api/chat/send.php', {
          method: 'POST',
          body: formData
        });
        const data = await res.json();

        if (!res.ok || data.ok === false) {
          showError(data.message || 'Failed to send message.');
          return;
        }

        messageInputEl.value = '';
        attachmentInputEl.value = '';
        attachmentPreviewEl.classList.add('d-none');
        attachmentPreviewNameEl.textContent = '';

        if (data.message_row) {
          upsertMessages([data.message_row], { scrollToBottom: true });
        } else {
          await ChatPoller.pollOnce();
        }
      } catch (err) {
        showError('Network error while sending message.');
      } finally {
        messageInputEl.disabled = false;
        sendBtnEl.disabled = false;
        attachBtnEl.disabled = false;
        emojiBtnEl.disabled = false;
        messageInputEl.focus();
      }
    });
    const initialPeerId = Number(new URLSearchParams(window.location.search).get('user_id') || 0);
    if (initialPeerId > 0) {
      const targetBtn = peerListEl.querySelector('.user-item[data-peer-id="' + initialPeerId + '"]');
      if (targetBtn) {
        targetBtn.click();
      }
    }
  })();
</script>
</body>
</html>