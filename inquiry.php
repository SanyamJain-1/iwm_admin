<?php

require_once __DIR__ . '/includes/auth.php';
require_login();

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/inquiry_stats.php';

$rawFrom = trim((string) ($_GET['from'] ?? ''));
$rawTo = trim((string) ($_GET['to'] ?? ''));
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$selectedSort = strtolower(trim((string) ($_GET['sort'] ?? 'desc'))) === 'asc' ? 'asc' : 'desc';
$selectedStatus = strtolower(trim((string) ($_GET['status'] ?? 'not_replied'))) === 'replied' ? 'replied' : 'not_replied';

$fromDateTime = normalize_datetime_input($rawFrom, false);
$toDateTime = normalize_datetime_input($rawTo, true);

$filterError = '';
if ($rawFrom !== '' && $fromDateTime === null) {
    $filterError = 'Invalid "From Date & Time" format.';
} elseif ($rawTo !== '' && $toDateTime === null) {
    $filterError = 'Invalid "To Date & Time" format.';
} elseif ($fromDateTime !== null && $toDateTime !== null && $fromDateTime > $toDateTime) {
    $filterError = '"From Date & Time" cannot be later than "To Date & Time".';
}

$flashSuccess = '';
$flashError = '';
$activeReplyInquiry = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_reply') {
    $rawFrom = trim((string) ($_POST['from'] ?? $rawFrom));
    $rawTo = trim((string) ($_POST['to'] ?? $rawTo));
    $searchQuery = trim((string) ($_POST['q'] ?? $searchQuery));
    $selectedSort = strtolower(trim((string) ($_POST['sort'] ?? $selectedSort))) === 'asc' ? 'asc' : 'desc';
    $selectedStatus = strtolower(trim((string) ($_POST['status'] ?? $selectedStatus))) === 'replied' ? 'replied' : 'not_replied';

    $fromDateTime = normalize_datetime_input($rawFrom, false);
    $toDateTime = normalize_datetime_input($rawTo, true);

    $postedCsrf = (string) ($_POST['csrf_token'] ?? '');
    $sessionCsrf = (string) ($_SESSION['csrf_token'] ?? '');
    $inquiryId = (int) ($_POST['inquiry_id'] ?? 0);

    if ($sessionCsrf === '' || !hash_equals($sessionCsrf, $postedCsrf)) {
        $flashError = 'Invalid security token. Please refresh the page and try again.';
        if ($inquiryId > 0) {
            $activeReplyInquiry = get_inquiry_by_id($pdo, $inquiryId);
        }
    } else {
        $subject = (string) ($_POST['subject'] ?? '');
        $replyMessage = (string) ($_POST['reply_message'] ?? '');
        $adminSender = (string) ($_SESSION['username'] ?? 'Admin');

        $result = send_inquiry_reply($pdo, $inquiryId, $subject, $replyMessage, $adminSender);
        if ($result['ok']) {
            $flashSuccess = $result['message'];
        } else {
            $flashError = $result['message'];
            $activeReplyInquiry = get_inquiry_by_id($pdo, $inquiryId);
        }
    }
}

$replyTargetId = isset($_GET['reply_id']) ? (int) $_GET['reply_id'] : 0;
if ($activeReplyInquiry === null && $replyTargetId > 0) {
    $activeReplyInquiry = get_inquiry_by_id($pdo, $replyTargetId);
}

$inquiries = ($filterError === '')
    ? get_inquiries($pdo, $fromDateTime, $toDateTime, $searchQuery, $selectedSort)
    : [];

$repliesByInquiry = [];
if (!empty($inquiries)) {
    $ids = array_map(static fn(array $r): int => (int) $r['id'], $inquiries);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $histStmt = $pdo->prepare(
        "SELECT id, inquiry_id, sent_by, subject, reply_message, sent_at
         FROM inquiry_replies
         WHERE inquiry_id IN ({$placeholders})
         ORDER BY sent_at DESC, id DESC"
    );
    $histStmt->execute($ids);
    foreach ($histStmt->fetchAll() as $hRow) {
        $iid = (int) $hRow['inquiry_id'];
        $repliesByInquiry[$iid][] = [
            'id'            => (int) $hRow['id'],
            'sent_by'       => (string) ($hRow['sent_by'] ?? 'Admin'),
            'subject'       => (string) ($hRow['subject'] ?? ''),
            'reply_message' => (string) ($hRow['reply_message'] ?? ''),
            'sent_at'       => (string) ($hRow['sent_at'] ?? ''),
        ];
    }
}

foreach ($inquiries as &$item) {
    $iid = (int) $item['id'];
    $history = $repliesByInquiry[$iid] ?? [];
    if (empty($history) && (!empty($item['reply_message']) || !empty($item['replied_at']))) {
        $history[] = [
            'id'            => 0,
            'sent_by'       => 'Admin',
            'subject'       => 'Re: Inquiry #' . $iid,
            'reply_message' => (string) ($item['reply_message'] ?? ''),
            'sent_at'       => (string) ($item['replied_at'] ?? ''),
        ];
    }
    $item['replies'] = $history;
}
unset($item);

$repliedInquiries = [];
$notRepliedInquiries = [];
foreach ($inquiries as $row) {
    if (!empty($row['replied_at'])) {
        $repliedInquiries[] = $row;
    } else {
        $notRepliedInquiries[] = $row;
    }
}

$totalCount = count($inquiries);
$repliedCount = count($repliedInquiries);
$notRepliedCount = count($notRepliedInquiries);
$visibleInquiries = $selectedStatus === 'replied' ? $repliedInquiries : $notRepliedInquiries;

function build_inquiry_url(
    string $from,
    string $to,
    string $q,
    string $sort,
    string $status = 'not_replied',
    ?int $replyId = null
): string {
    $params = [
        'sort'   => $sort,
        'status' => $status === 'replied' ? 'replied' : 'not_replied',
    ];
    if ($from !== '') {
        $params['from'] = $from;
    }
    if ($to !== '') {
        $params['to'] = $to;
    }
    if ($q !== '') {
        $params['q'] = $q;
    }
    if ($replyId !== null && $replyId > 0) {
        $params['reply_id'] = $replyId;
    }

    return 'inquiry.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

$hasFailedPostModal = ($_SERVER['REQUEST_METHOD'] === 'POST' && $activeReplyInquiry !== null);
$modalInquiryId = $activeReplyInquiry !== null ? (int) $activeReplyInquiry['id'] : 0;
$modalDisplayName = $activeReplyInquiry !== null ? (string) $activeReplyInquiry['display_name'] : '';
$modalEmail = $activeReplyInquiry !== null ? (string) $activeReplyInquiry['email'] : '';
$modalCreatedAt = $activeReplyInquiry !== null ? (string) $activeReplyInquiry['created_at'] : '';
$modalInquiryContent = $activeReplyInquiry !== null ? (string) $activeReplyInquiry['inquiry_content'] : '';
$modalReplies = $modalInquiryId > 0 ? get_inquiry_replies($pdo, $modalInquiryId) : [];
$modalSubject = $hasFailedPostModal
    ? (string) ($_POST['subject'] ?? ('Re: Inquiry #' . $modalInquiryId))
    : ($modalInquiryId > 0 ? 'Re: Inquiry #' . $modalInquiryId : '');
$modalReplyMessage = $hasFailedPostModal
    ? (string) ($_POST['reply_message'] ?? '')
    : '';

$csrfToken = get_csrf_token();
$pageTitle = 'Inquiry - iwm_admin';
require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div class="d-flex align-items-center gap-2">
    <h1 class="h3 mb-0">User Inquiries</h1>
    <span id="inquirySyncStatus" class="small text-success"></span>
  </div>
  <button type="button" id="refreshInquiryBtn" class="btn btn-sm btn-outline-secondary">Refresh Now</button>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="card shadow-sm border-0 h-100">
      <div class="card-body">
        <div class="small text-muted mb-1">Total Inquiries</div>
        <div id="totalInquiriesCount" class="h4 mb-0 fw-bold"><?= number_format($totalCount) ?></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="card shadow-sm border-0 h-100">
      <div class="card-body">
        <div class="small text-muted mb-1">Replied Inquiries</div>
        <div id="repliedInquiriesCount" class="h4 mb-0 fw-bold text-success"><?= number_format($repliedCount) ?></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="card shadow-sm border-0 h-100">
      <div class="card-body">
        <div class="small text-muted mb-1">Not Replied Inquiries</div>
        <div id="notRepliedInquiriesCount" class="h4 mb-0 fw-bold text-warning"><?= number_format($notRepliedCount) ?></div>
      </div>
    </div>
  </div>
</div>

<?php if ($flashSuccess !== ''): ?>
  <div class="alert alert-success alert-dismissible fade show" role="alert">
    <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<?php if ($flashError !== ''): ?>
  <div class="alert alert-danger alert-dismissible fade show" role="alert">
    <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<div class="card shadow-sm border-0 mb-4">
  <div class="card-body">
    <form method="GET" action="inquiry.php" class="row g-3 align-items-end">
      <input type="hidden" name="status" value="<?= htmlspecialchars($selectedStatus, ENT_QUOTES, 'UTF-8') ?>" />

      <div class="col-12 col-md-3">
        <label for="q" class="form-label small text-muted mb-1">Search</label>
        <input
          type="search"
          id="q"
          name="q"
          class="form-control"
          placeholder="Name, email, phone, user ID, text..."
          value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>"
        />
      </div>

      <div class="col-12 col-md-3">
        <label for="from" class="form-label small text-muted mb-1">From Date &amp; Time</label>
        <input
          type="datetime-local"
          id="from"
          name="from"
          class="form-control"
          value="<?= htmlspecialchars($rawFrom, ENT_QUOTES, 'UTF-8') ?>"
        />
      </div>

      <div class="col-12 col-md-3">
        <label for="to" class="form-label small text-muted mb-1">To Date &amp; Time</label>
        <input
          type="datetime-local"
          id="to"
          name="to"
          class="form-control"
          value="<?= htmlspecialchars($rawTo, ENT_QUOTES, 'UTF-8') ?>"
        />
      </div>

      <div class="col-12 col-md-3">
        <label for="sort" class="form-label small text-muted mb-1">Sort by Date &amp; Time</label>
        <select id="sort" name="sort" class="form-select">
          <option value="desc" <?= $selectedSort === 'desc' ? 'selected' : '' ?>>Newest First (DESC)</option>
          <option value="asc" <?= $selectedSort === 'asc' ? 'selected' : '' ?>>Oldest First (ASC)</option>
        </select>
      </div>

      <div class="col-12 d-flex flex-wrap gap-2">
        <button type="submit" class="btn btn-primary">Apply</button>
        <?php if ($rawFrom !== '' || $rawTo !== '' || $searchQuery !== '' || $selectedSort !== 'desc' || $selectedStatus !== 'not_replied'): ?>
          <a href="inquiry.php" class="btn btn-outline-secondary">Reset All</a>
        <?php endif; ?>
      </div>
    </form>

    <?php if ($filterError !== ''): ?>
      <div class="alert alert-warning mt-3 mb-0 py-2" role="alert">
        <?= htmlspecialchars($filterError, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div class="btn-group" role="group" aria-label="Switch between not replied and replied inquiries">
    <button
      type="button"
      id="switchNotRepliedBtn"
      data-status="not_replied"
      class="btn <?= $selectedStatus === 'not_replied' ? 'btn-warning text-dark fw-semibold' : 'btn-outline-warning text-dark' ?>"
    >
      Not Replied (<span id="notRepliedTriggerCount"><?= number_format($notRepliedCount) ?></span>)
    </button>
    <button
      type="button"
      id="switchRepliedBtn"
      data-status="replied"
      class="btn <?= $selectedStatus === 'replied' ? 'btn-success fw-semibold' : 'btn-outline-success' ?>"
    >
      Replied (<span id="repliedTriggerCount"><?= number_format($repliedCount) ?></span>)
    </button>
  </div>

  <div class="btn-group btn-group-sm" role="group" aria-label="Quick date time sort">
    <a href="<?= htmlspecialchars(build_inquiry_url($rawFrom, $rawTo, $searchQuery, 'desc', $selectedStatus), ENT_QUOTES, 'UTF-8') ?>" class="btn <?= $selectedSort === 'desc' ? 'btn-dark' : 'btn-outline-dark' ?>">Newest First</a>
    <a href="<?= htmlspecialchars(build_inquiry_url($rawFrom, $rawTo, $searchQuery, 'asc', $selectedStatus), ENT_QUOTES, 'UTF-8') ?>" class="btn <?= $selectedSort === 'asc' ? 'btn-dark' : 'btn-outline-dark' ?>">Oldest First</a>
  </div>
</div>

<div class="card shadow-sm border-0">
  <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h2 class="h6 mb-0">
      <span id="activeViewHeading"><?= $selectedStatus === 'replied' ? 'Replied Inquiries' : 'Not Replied Inquiries' ?></span>
      <span class="text-muted fw-normal ms-1">
        (<?= $selectedSort === 'asc' ? 'Oldest to Newest' : 'Newest to Oldest' ?>)
      </span>
    </h2>
  </div>

  <div class="card-body">
    <div class="table-responsive">
      <table id="inquiriesTable" class="table table-hover align-middle mb-0 w-100">
        <thead class="table-light">
          <tr>
            <th>User ID</th>
            <th>User Name</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Inquiry &amp; Reply History</th>
            <th>Inquiry Date &amp; Time</th>
            <th class="text-end">Reply</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($visibleInquiries)): ?>
            <?php foreach ($visibleInquiries as $row): ?>
              <?php
                $hasReplied = !empty($row['replied_at']);
                $rowId = (int) $row['id'];
                $rowName = (string) $row['display_name'];
                $rowEmail = (string) $row['email'];
                $rowCreatedAt = (string) $row['created_at'];
                $rowContent = (string) $row['inquiry_content'];
                $rowReplies = $row['replies'] ?? [];
                $rowDefaultSubject = 'Re: Inquiry #' . $rowId;
              ?>
              <tr>
                <td><?= $row['user_id'] !== null ? (int) $row['user_id'] : '<span class="text-muted">N/A</span>' ?></td>
                <td><?= htmlspecialchars($rowName, ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($rowEmail, ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string) $row['phone'], ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                  <div><?= nl2br(htmlspecialchars($rowContent, ENT_QUOTES, 'UTF-8')) ?></div>
                  <?php if ($hasReplied && !empty($rowReplies)): ?>
                    <div class="mt-2 pt-2 border-top">
                      <div class="small fw-semibold text-success mb-1">Reply History (<?= count($rowReplies) ?>)</div>
                      <?php foreach ($rowReplies as $rep): ?>
                        <div class="bg-light border rounded p-2 mb-1 small">
                          <div class="text-muted">
                            <strong><?= htmlspecialchars((string) $rep['sent_by'], ENT_QUOTES, 'UTF-8') ?></strong>
                            <?php if (!empty($rep['sent_at'])): ?>
                              &bull; <?= htmlspecialchars((string) $rep['sent_at'], ENT_QUOTES, 'UTF-8') ?>
                            <?php endif; ?>
                            <?php if (!empty($rep['subject'])): ?>
                              &bull; <em><?= htmlspecialchars((string) $rep['subject'], ENT_QUOTES, 'UTF-8') ?></em>
                            <?php endif; ?>
                          </div>
                          <div class="mt-1"><?= nl2br(htmlspecialchars((string) $rep['reply_message'], ENT_QUOTES, 'UTF-8')) ?></div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td class="text-nowrap"><?= htmlspecialchars($rowCreatedAt, ENT_QUOTES, 'UTF-8') ?></td>
                <td class="text-end text-nowrap">
                  <button
                    type="button"
                    class="btn btn-sm open-reply-modal-btn <?= $hasReplied ? 'btn-outline-success' : 'btn-outline-primary' ?>"
                    data-inquiry-id="<?= $rowId ?>"
                    data-display-name="<?= htmlspecialchars($rowName, ENT_QUOTES, 'UTF-8') ?>"
                    data-email="<?= htmlspecialchars($rowEmail, ENT_QUOTES, 'UTF-8') ?>"
                    data-created-at="<?= htmlspecialchars($rowCreatedAt, ENT_QUOTES, 'UTF-8') ?>"
                    data-content="<?= htmlspecialchars($rowContent, ENT_QUOTES, 'UTF-8') ?>"
                    data-subject="<?= htmlspecialchars($rowDefaultSubject, ENT_QUOTES, 'UTF-8') ?>"
                    data-replies="<?= htmlspecialchars(json_encode($rowReplies, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
                  >
                    <?= $hasReplied ? 'Reply Again' : 'Reply' ?>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal fade" id="replyMailModal" tabindex="-1" aria-labelledby="replyMailModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow d-flex flex-column overflow-hidden">
      <div class="modal-header bg-primary text-white">
        <h2 class="modal-title h6 mb-0" id="replyMailModalLabel">
          Reply to <span id="modalRecipientName"><?= htmlspecialchars($modalDisplayName, ENT_QUOTES, 'UTF-8') ?></span>
          (<span id="modalRecipientEmail"><?= htmlspecialchars($modalEmail, ENT_QUOTES, 'UTF-8') ?></span>)
        </h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form method="POST" action="<?= htmlspecialchars(build_inquiry_url($rawFrom, $rawTo, $searchQuery, $selectedSort, $selectedStatus), ENT_QUOTES, 'UTF-8') ?>" class="d-flex flex-column flex-grow-1 overflow-hidden">
        <div class="modal-body overflow-y-auto" style="max-height: calc(100vh - 13rem);">
          <input type="hidden" name="action" value="send_reply" />
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
          <input type="hidden" id="modalInquiryId" name="inquiry_id" value="<?= $modalInquiryId ?>" />
          <input type="hidden" name="from" value="<?= htmlspecialchars($rawFrom, ENT_QUOTES, 'UTF-8') ?>" />
          <input type="hidden" name="to" value="<?= htmlspecialchars($rawTo, ENT_QUOTES, 'UTF-8') ?>" />
          <input type="hidden" name="q" value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>" />
          <input type="hidden" name="sort" value="<?= htmlspecialchars($selectedSort, ENT_QUOTES, 'UTF-8') ?>" />
          <input type="hidden" id="modalStatusInput" name="status" value="<?= htmlspecialchars($selectedStatus, ENT_QUOTES, 'UTF-8') ?>" />

          <div class="bg-light border rounded p-3 mb-3">
            <div class="small text-muted mb-1">
              Inquiry #<span id="modalInquiryMetaId"><?= $modalInquiryId ?></span>
              &bull; Submitted <span id="modalInquiryMetaDate"><?= htmlspecialchars($modalCreatedAt, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div id="modalOriginalInquiry"><?= nl2br(htmlspecialchars($modalInquiryContent, ENT_QUOTES, 'UTF-8')) ?></div>
          </div>

          <div id="modalReplyHistorySection" class="mb-3 <?= empty($modalReplies) ? 'd-none' : '' ?>">
            <div class="small fw-semibold text-muted mb-1">Previous Replies</div>
            <div id="modalReplyHistoryList">
              <?php foreach ($modalReplies as $rep): ?>
                <div class="bg-light border rounded p-2 mb-2 small">
                  <div class="text-muted">
                    <strong><?= htmlspecialchars((string) $rep['sent_by'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <?php if (!empty($rep['sent_at'])): ?>
                      &bull; <?= htmlspecialchars((string) $rep['sent_at'], ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                    <?php if (!empty($rep['subject'])): ?>
                      &bull; <em><?= htmlspecialchars((string) $rep['subject'], ENT_QUOTES, 'UTF-8') ?></em>
                    <?php endif; ?>
                  </div>
                  <div class="mt-1"><?= nl2br(htmlspecialchars((string) $rep['reply_message'], ENT_QUOTES, 'UTF-8')) ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="mb-3">
            <label for="modalSubject" class="form-label small text-muted">Email Subject</label>
            <input
              type="text"
              id="modalSubject"
              name="subject"
              class="form-control"
              value="<?= htmlspecialchars($modalSubject, ENT_QUOTES, 'UTF-8') ?>"
              required
            />
          </div>

          <div class="mb-0">
            <label for="modalReplyMessage" class="form-label small text-muted">Reply Message</label>
            <textarea
              id="modalReplyMessage"
              name="reply_message"
              rows="5"
              class="form-control"
              placeholder="Type your response to the user..."
              required
            ><?= htmlspecialchars($modalReplyMessage, ENT_QUOTES, 'UTF-8') ?></textarea>
          </div>
        </div>

        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Send Email Reply</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
  window.addEventListener('load', function () {
    const filterFrom = <?= json_encode($rawFrom) ?>;
    const filterTo = <?= json_encode($rawTo) ?>;
    const filterQ = <?= json_encode($searchQuery) ?>;
    const filterSort = <?= json_encode($selectedSort) ?>;
    let currentStatus = <?= json_encode($selectedStatus) ?>;
    const hasFilterError = <?= json_encode($filterError !== '') ?>;
    const autoOpenModal = <?= json_encode($activeReplyInquiry !== null) ?>;
    const hasFailedPostModal = <?= json_encode($hasFailedPostModal) ?>;

    let cachedAllInquiries = <?= json_encode($inquiries) ?>;

    const totalCountEl = document.getElementById('totalInquiriesCount');
    const repliedCountEl = document.getElementById('repliedInquiriesCount');
    const notRepliedCountEl = document.getElementById('notRepliedInquiriesCount');
    const notRepliedTriggerCountEl = document.getElementById('notRepliedTriggerCount');
    const repliedTriggerCountEl = document.getElementById('repliedTriggerCount');
    const switchNotRepliedBtn = document.getElementById('switchNotRepliedBtn');
    const switchRepliedBtn = document.getElementById('switchRepliedBtn');
    const activeViewHeadingEl = document.getElementById('activeViewHeading');
    const modalStatusInput = document.getElementById('modalStatusInput');
    const statusEl = document.getElementById('inquirySyncStatus');
    const refreshBtn = document.getElementById('refreshInquiryBtn');
    const modalEl = document.getElementById('replyMailModal');
    const bsModal = (window.bootstrap && modalEl) ? new window.bootstrap.Modal(modalEl) : null;

    function escapeHtml(value) {
      const div = document.createElement('div');
      div.textContent = value ?? '';
      return div.innerHTML;
    }

    function nl2brSafe(value) {
      return escapeHtml(value).replace(/\r?\n/g, '<br>');
    }

    function buildHistoryHtml(replies) {
      const list = Array.isArray(replies) ? replies : [];
      if (list.length === 0) return '';
      return list.map((rep) => {
        const sender = escapeHtml(rep.sent_by || 'Admin');
        const sentAt = rep.sent_at ? ` &bull; ${escapeHtml(rep.sent_at)}` : '';
        const subj = rep.subject ? ` &bull; <em>${escapeHtml(rep.subject)}</em>` : '';
        const body = nl2brSafe(rep.reply_message || '');
        return `<div class="bg-light border rounded p-2 mb-2 small">`
          + `<div class="text-muted"><strong>${sender}</strong>${sentAt}${subj}</div>`
          + `<div class="mt-1">${body}</div>`
          + `</div>`;
      }).join('');
    }

    function renderModalHistory(replies) {
      const sectionEl = document.getElementById('modalReplyHistorySection');
      const listEl = document.getElementById('modalReplyHistoryList');
      if (!sectionEl || !listEl) return;
      const html = buildHistoryHtml(replies);
      listEl.innerHTML = html;
      sectionEl.classList.toggle('d-none', html === '');
    }

    function openReplyModal(data, preserveDraft) {
      const id = Number(data.inquiryId || 0);
      document.getElementById('modalInquiryId').value = String(id);
      document.getElementById('modalInquiryMetaId').textContent = String(id);
      document.getElementById('modalRecipientName').textContent = data.displayName || '';
      document.getElementById('modalRecipientEmail').textContent = data.email || '';
      document.getElementById('modalInquiryMetaDate').textContent = data.createdAt || '';
      document.getElementById('modalOriginalInquiry').innerHTML = nl2brSafe(data.content || '');
      renderModalHistory(data.replies || []);

      if (!preserveDraft) {
        document.getElementById('modalSubject').value = data.subject || `Re: Inquiry #${id}`;
        document.getElementById('modalReplyMessage').value = '';
      }

      if (bsModal) {
        bsModal.show();
      }
    }

    document.addEventListener('click', function (event) {
      const btn = event.target.closest('.open-reply-modal-btn');
      if (!btn) return;
      let parsedReplies = [];
      try {
        parsedReplies = JSON.parse(btn.dataset.replies || '[]');
      } catch (e) {
        parsedReplies = [];
      }
      openReplyModal({
        inquiryId: btn.dataset.inquiryId,
        displayName: btn.dataset.displayName,
        email: btn.dataset.email,
        createdAt: btn.dataset.createdAt,
        content: btn.dataset.content,
        subject: btn.dataset.subject,
        replies: parsedReplies
      }, false);
    });

    let inquiryTable = null;
    if (window.jQuery && jQuery.fn.DataTable) {
      inquiryTable = jQuery('#inquiriesTable').DataTable({
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        searching: true,
        paging: true,
        info: true,
        order: [],
        language: {
          emptyTable: 'No inquiries match your current search or filter.',
          search: 'Quick Search:'
        },
        columnDefs: [
          { orderable: true, targets: [1, 2, 3] },
          { orderable: false, targets: '_all' },
          { className: 'text-nowrap', targets: [5] },
          { className: 'text-end text-nowrap', targets: [6] }
        ]
      });
    }

    function syncTriggerAppearance() {
      const isReplied = currentStatus === 'replied';

      if (switchNotRepliedBtn) {
        switchNotRepliedBtn.className = isReplied
          ? 'btn btn-outline-warning text-dark'
          : 'btn btn-warning text-dark fw-semibold';
      }
      if (switchRepliedBtn) {
        switchRepliedBtn.className = isReplied
          ? 'btn btn-success fw-semibold'
          : 'btn btn-outline-success';
      }
      if (activeViewHeadingEl) {
        activeViewHeadingEl.textContent = isReplied ? 'Replied Inquiries' : 'Not Replied Inquiries';
      }
      if (modalStatusInput) {
        modalStatusInput.value = currentStatus;
      }

      const filterFormStatus = document.querySelector('form[action="inquiry.php"] input[name="status"]');
      if (filterFormStatus) {
        filterFormStatus.value = currentStatus;
      }

      const url = new URL(window.location.href);
      url.searchParams.set('status', currentStatus);
      window.history.replaceState({}, '', url.toString());
    }

    function renderActiveView(allItems) {
      const items = Array.isArray(allItems) ? allItems : [];
      const repliedRows = items.filter((item) => Boolean(item.replied_at));
      const notRepliedRows = items.filter((item) => !Boolean(item.replied_at));

      if (totalCountEl) totalCountEl.textContent = Number(items.length).toLocaleString();
      if (repliedCountEl) repliedCountEl.textContent = Number(repliedRows.length).toLocaleString();
      if (notRepliedCountEl) notRepliedCountEl.textContent = Number(notRepliedRows.length).toLocaleString();
      if (repliedTriggerCountEl) repliedTriggerCountEl.textContent = Number(repliedRows.length).toLocaleString();
      if (notRepliedTriggerCountEl) notRepliedTriggerCountEl.textContent = Number(notRepliedRows.length).toLocaleString();

      if (!inquiryTable) return;

      const activeRows = currentStatus === 'replied' ? repliedRows : notRepliedRows;
      const currentSearch = inquiryTable.search();
      const currentPage = inquiryTable.page();

      inquiryTable.clear();
      if (activeRows.length > 0) {
        const rowsData = activeRows.map((row) => {
          const hasReplied = Boolean(row.replied_at);
          const replies = Array.isArray(row.replies) ? row.replies : [];
          const userIdHtml = row.user_id !== null
            ? escapeHtml(String(row.user_id))
            : '<span class="text-muted">N/A</span>';

          let historyBlock = '';
          if (hasReplied && replies.length > 0) {
            const entriesHtml = replies.map((rep) => {
              const sender = escapeHtml(rep.sent_by || 'Admin');
              const sentAt = rep.sent_at ? ` &bull; ${escapeHtml(rep.sent_at)}` : '';
              const subj = rep.subject ? ` &bull; <em>${escapeHtml(rep.subject)}</em>` : '';
              const body = nl2brSafe(rep.reply_message || '');
              return `<div class="bg-light border rounded p-2 mb-1 small">`
                + `<div class="text-muted"><strong>${sender}</strong>${sentAt}${subj}</div>`
                + `<div class="mt-1">${body}</div>`
                + `</div>`;
            }).join('');
            historyBlock = `<div class="mt-2 pt-2 border-top">`
              + `<div class="small fw-semibold text-success mb-1">Reply History (${replies.length})</div>`
              + `${entriesHtml}</div>`;
          }

          const contentHtml = `<div>${nl2brSafe(row.inquiry_content)}</div>${historyBlock}`;

          const btnClass = hasReplied ? 'btn-outline-success' : 'btn-outline-primary';
          const btnLabel = hasReplied ? 'Reply Again' : 'Reply';
          const defaultSubject = `Re: Inquiry #${row.id}`;
          const repliesAttr = escapeHtml(JSON.stringify(replies));
          const replyBtnHtml = `<button type="button" class="btn btn-sm open-reply-modal-btn ${btnClass}"`
            + ` data-inquiry-id="${escapeHtml(String(row.id))}"`
            + ` data-display-name="${escapeHtml(row.display_name)}"`
            + ` data-email="${escapeHtml(row.email)}"`
            + ` data-created-at="${escapeHtml(row.created_at)}"`
            + ` data-content="${escapeHtml(row.inquiry_content)}"`
            + ` data-subject="${escapeHtml(defaultSubject)}"`
            + ` data-replies="${repliesAttr}"`
            + `>${btnLabel}</button>`;

          return [
            userIdHtml,
            escapeHtml(row.display_name),
            escapeHtml(row.email),
            escapeHtml(row.phone),
            contentHtml,
            escapeHtml(row.created_at),
            replyBtnHtml
          ];
        });
        inquiryTable.rows.add(rowsData);
      }

      inquiryTable.search(currentSearch).draw(false);

      const pageInfo = inquiryTable.page.info();
      if (currentPage < pageInfo.pages) {
        inquiryTable.page(currentPage).draw('page');
      }
    }

    function switchStatusView(nextStatus) {
      if (nextStatus !== 'replied' && nextStatus !== 'not_replied') return;
      currentStatus = nextStatus;
      syncTriggerAppearance();
      if (inquiryTable) {
        inquiryTable.page(0);
      }
      renderActiveView(cachedAllInquiries);
    }

    if (switchNotRepliedBtn) {
      switchNotRepliedBtn.addEventListener('click', function () {
        switchStatusView('not_replied');
      });
    }

    if (switchRepliedBtn) {
      switchRepliedBtn.addEventListener('click', function () {
        switchStatusView('replied');
      });
    }

    async function refreshInquiryData() {
      if (hasFilterError) return;
      try {
        const params = new URLSearchParams({
          from: filterFrom,
          to: filterTo,
          q: filterQ,
          sort: filterSort
        });
        const res = await fetch(`api/inquiry_data.php?${params.toString()}`, {
          credentials: 'same-origin'
        });
        if (!res.ok) return;
        const data = await res.json();

        cachedAllInquiries = Array.isArray(data.inquiries) ? data.inquiries : [];
        renderActiveView(cachedAllInquiries);

        if (statusEl) {
          statusEl.textContent = `Updated at ${data.fetched_at}`;
        }
      } catch (err) {
        if (statusEl) {
          statusEl.textContent = 'Sync paused';
        }
      }
    }

    if (autoOpenModal && bsModal) {
      if (hasFailedPostModal) {
        bsModal.show();
      } else {
        openReplyModal({
          inquiryId: <?= json_encode($modalInquiryId) ?>,
          displayName: <?= json_encode($modalDisplayName) ?>,
          email: <?= json_encode($modalEmail) ?>,
          createdAt: <?= json_encode($modalCreatedAt) ?>,
          content: <?= json_encode($modalInquiryContent) ?>,
          subject: <?= json_encode($modalSubject) ?>,
          replies: <?= json_encode($modalReplies) ?>
        }, false);
      }
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', refreshInquiryData);
    }

    setInterval(refreshInquiryData, 15000);
  });
</script>
<?php
require_once __DIR__ . '/includes/footer.php';