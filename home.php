<?php

require_once __DIR__ . '/includes/auth.php';
require_super_user();

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/user_stats.php';

$allowedStages = ['joined', 'registered', 'onboarding'];
$selectedStage = $_GET['stage'] ?? 'joined';
if (!in_array($selectedStage, $allowedStages, true)) {
    $selectedStage = 'joined';
}

$allowedPeriods = ['all', 'today', '7d', 'month'];
$selectedPeriod = $_GET['period'] ?? 'all';
if (!in_array($selectedPeriod, $allowedPeriods, true)) {
    $selectedPeriod = 'all';
}

$stageLabels = [
    'joined'     => 'Joined Users',
    'registered' => 'Started Registration',
    'onboarding' => 'On Onboarding Step',
];

$stageTotals = get_funnel_stage_stats($pdo);
$activeStageStats = get_stage_period_stats($pdo, $selectedStage);
$usersList = get_recent_users_by_stage($pdo, $selectedStage, $selectedPeriod);

$csrfToken = get_csrf_token();
$pageTitle = 'Home - iwm_admin';
$extraCss = ['assets/css/home.css'];
$username = htmlspecialchars((string) ($_SESSION['username'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');

require_once __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div>
    <h1 class="page-title">Welcome, <?= $username ?>!</h1>
    <p class="page-subtitle">
      Track users across joined, registration started, and onboarding step stages.
      <span id="liveSyncStatus" class="sync-pill ms-2">Live updates active</span>
    </p>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <button type="button" id="refreshHomeBtn" class="btn btn-sm btn-outline-secondary">Refresh Now</button>
    <a href="analytics.php?period=<?= urlencode($selectedPeriod) ?>" class="btn btn-sm btn-outline-primary">View Charts</a>
    <div class="btn-group" role="group" aria-label="Filter by period">
      <a href="home.php?stage=<?= urlencode($selectedStage) ?>&amp;period=all" class="btn btn-sm <?= $selectedPeriod === 'all' ? 'btn-primary' : 'btn-outline-primary' ?>">All</a>
      <a href="home.php?stage=<?= urlencode($selectedStage) ?>&amp;period=today" class="btn btn-sm <?= $selectedPeriod === 'today' ? 'btn-primary' : 'btn-outline-primary' ?>">Today</a>
      <a href="home.php?stage=<?= urlencode($selectedStage) ?>&amp;period=7d" class="btn btn-sm <?= $selectedPeriod === '7d' ? 'btn-primary' : 'btn-outline-primary' ?>">Last 7 Days</a>
      <a href="home.php?stage=<?= urlencode($selectedStage) ?>&amp;period=month" class="btn btn-sm <?= $selectedPeriod === 'month' ? 'btn-primary' : 'btn-outline-primary' ?>">This Month</a>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <a href="home.php?stage=joined&amp;period=<?= urlencode($selectedPeriod) ?>" class="text-decoration-none d-block h-100">
      <div class="stage-card stage-card--joined <?= $selectedStage === 'joined' ? 'is-selected' : '' ?>">
        <span class="stage-pill stage-pill--joined">Stage 1</span>
        <div class="stat-label">Joined Users</div>
        <div id="totalJoined" class="stat-value"><?= number_format((int) $stageTotals['joined']) ?></div>
      </div>
    </a>
  </div>
  <div class="col-12 col-md-4">
    <a href="home.php?stage=registered&amp;period=<?= urlencode($selectedPeriod) ?>" class="text-decoration-none d-block h-100">
      <div class="stage-card stage-card--registered <?= $selectedStage === 'registered' ? 'is-selected' : '' ?>">
        <span class="stage-pill stage-pill--registered">Stage 2</span>
        <div class="stat-label">Started Registration</div>
        <div id="totalRegistered" class="stat-value"><?= number_format((int) $stageTotals['registered']) ?></div>
      </div>
    </a>
  </div>
  <div class="col-12 col-md-4">
    <a href="home.php?stage=onboarding&amp;period=<?= urlencode($selectedPeriod) ?>" class="text-decoration-none d-block h-100">
      <div class="stage-card stage-card--onboarding <?= $selectedStage === 'onboarding' ? 'is-selected' : '' ?>">
        <span class="stage-pill stage-pill--onboarding">Stage 3</span>
        <div class="stat-label">On Onboarding Step</div>
        <div id="totalOnboarding" class="stat-value"><?= number_format((int) $stageTotals['onboarding']) ?></div>
      </div>
    </a>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="stat-card stat-card--total">
      <div class="stat-label">Stage Total</div>
      <div id="statStageTotal" class="stat-value"><?= number_format((int) $activeStageStats['total']) ?></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card stat-card--today">
      <div class="stat-label">Today</div>
      <div id="statToday" class="stat-value"><?= number_format((int) $activeStageStats['today']) ?></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card stat-card--week">
      <div class="stat-label">Last 7 Days</div>
      <div id="statLast7Days" class="stat-value"><?= number_format((int) $activeStageStats['last_7_days']) ?></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card stat-card--month">
      <div class="stat-label">This Month</div>
      <div id="statThisMonth" class="stat-value"><?= number_format((int) $activeStageStats['this_month']) ?></div>
    </div>
  </div>
</div>

<div class="panel-card">
  <div class="panel-card-header">
    <h2 id="stageTableHeading" class="h6 mb-0">
      <?= htmlspecialchars($stageLabels[$selectedStage], ENT_QUOTES, 'UTF-8') ?>
      (<?= htmlspecialchars(strtoupper($selectedPeriod), ENT_QUOTES, 'UTF-8') ?>)
    </h2>
    <span class="stage-badge-indicator is-<?= htmlspecialchars($selectedStage, ENT_QUOTES, 'UTF-8') ?>">
      Click Edit on any row to modify details
    </span>
  </div>
  <div class="panel-card-body">
    <div class="table-responsive">
      <table id="membersTable" class="table table-hover align-middle mb-0 w-100">
        <thead>
          <tr>
            <th>#</th>
            <th>Name</th>
            <th>Email</th>
            <th>Contact</th>
            <th>Date Added</th>
            <th class="text-end">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($usersList)): ?>
            <?php foreach ($usersList as $member): ?>
              <?php
                $memberId = (int) $member['id'];
                $fullName = trim((string) $member['full_name'] . ' ' . (string) $member['last_name']);
              ?>
              <tr data-id="<?= $memberId ?>">
                <td><?= $memberId ?></td>
                <td class="col-name"><?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?></td>
                <td class="col-email"><?= htmlspecialchars((string) $member['email'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="col-contact"><?= htmlspecialchars((string) $member['contact_number'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="col-date"><?= htmlspecialchars((string) $member['date_added'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="col-action text-end">
                  <button type="button" class="btn btn-sm btn-outline-primary btn-edit-row">Edit</button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
  window.addEventListener('load', function () {
    const stage = <?= json_encode($selectedStage) ?>;
    const period = <?= json_encode($selectedPeriod) ?>;
    const csrfToken = <?= json_encode($csrfToken) ?>;
    const statusEl = document.getElementById('liveSyncStatus');
    const refreshBtn = document.getElementById('refreshHomeBtn');
    const tbodyEl = document.querySelector('#membersTable tbody');

    function escapeHtml(value) {
      const div = document.createElement('div');
      div.textContent = value ?? '';
      return div.innerHTML;
    }

    function formatInt(num) {
      return Number(num || 0).toLocaleString();
    }

    function actionButtonsHtml() {
      return '<button type="button" class="btn btn-sm btn-outline-primary btn-edit-row">Edit</button>';
    }

    function isAnyRowEditing() {
      return Boolean(tbodyEl && tbodyEl.querySelector('tr.is-row-editing'));
    }

    let dataTable = null;
    if (window.jQuery && jQuery.fn.DataTable) {
      dataTable = jQuery('#membersTable').DataTable({
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        searching: true,
        paging: true,
        info: true,
        order: [],
        language: {
          emptyTable: 'No users found for this stage or filter.',
          search: 'Search:'
        },
        columnDefs: [
          { orderable: true, targets: [1, 2, 3, 4] },
          { orderable: false, targets: [0, 5] }
        ],
        createdRow: function (row, data) {
          const idText = String(data[0] ?? '').replace(/<[^>]+>/g, '').trim();
          if (idText) {
            row.setAttribute('data-id', idText);
          }
          if (row.cells[1]) row.cells[1].classList.add('col-name');
          if (row.cells[2]) row.cells[2].classList.add('col-email');
          if (row.cells[3]) row.cells[3].classList.add('col-contact');
          if (row.cells[4]) row.cells[4].classList.add('col-date');
          if (row.cells[5]) row.cells[5].classList.add('col-action', 'text-end');
        }
      });
    }

    function renderRows(users) {
      if (!dataTable || isAnyRowEditing()) return;

      const currentSearch = dataTable.search();
      const currentPage = dataTable.page();

      dataTable.clear();
      if (users && users.length > 0) {
        const rowsData = users.map((u) => [
          escapeHtml(String(u.id)),
          escapeHtml(u.name),
          escapeHtml(u.email),
          escapeHtml(u.contact),
          escapeHtml(u.date_added),
          actionButtonsHtml()
        ]);
        dataTable.rows.add(rowsData);
      }

      dataTable.search(currentSearch).draw(false);

      const pageInfo = dataTable.page.info();
      if (currentPage < pageInfo.pages) {
        dataTable.page(currentPage).draw('page');
      }
    }

    function cancelRowEdit(tr) {
      const orig = tr._editOriginal;
      if (!orig) return;

      const nameTd = tr.querySelector('.col-name');
      const emailTd = tr.querySelector('.col-email');
      const contactTd = tr.querySelector('.col-contact');
      const actionTd = tr.querySelector('.col-action');

      if (nameTd) nameTd.textContent = orig.name;
      if (emailTd) emailTd.textContent = orig.email;
      if (contactTd) contactTd.textContent = orig.contact;
      if (actionTd) actionTd.innerHTML = actionButtonsHtml();

      tr.classList.remove('is-row-editing');
      delete tr._editOriginal;
    }

    function startRowEdit(tr) {
      if (!tr || tr.classList.contains('is-row-editing')) return;

      // Close any other currently open row edit first
      const activeRow = tbodyEl.querySelector('tr.is-row-editing');
      if (activeRow) {
        cancelRowEdit(activeRow);
      }

      const nameTd = tr.querySelector('.col-name');
      const emailTd = tr.querySelector('.col-email');
      const contactTd = tr.querySelector('.col-contact');
      const actionTd = tr.querySelector('.col-action');
      if (!nameTd || !emailTd || !contactTd || !actionTd) return;

      const originalName = nameTd.textContent.trim();
      const originalEmail = emailTd.textContent.trim();
      const originalContact = contactTd.textContent.trim();

      tr._editOriginal = {
        name: originalName,
        email: originalEmail,
        contact: originalContact
      };
      tr.classList.add('is-row-editing');

      nameTd.innerHTML = '<input type="text" class="row-edit-input input-name" value="' + escapeHtml(originalName) + '">';
      emailTd.innerHTML = '<input type="email" class="row-edit-input input-email" value="' + escapeHtml(originalEmail) + '">';
      contactTd.innerHTML = '<input type="text" class="row-edit-input input-contact" value="' + escapeHtml(originalContact) + '">';

      actionTd.innerHTML =
        '<div class="d-inline-flex gap-1">' +
        '<button type="button" class="btn btn-sm btn-success btn-save-row">Save</button>' +
        '<button type="button" class="btn btn-sm btn-secondary btn-cancel-row">Cancel</button>' +
        '</div>';

      const firstInput = nameTd.querySelector('input');
      if (firstInput) {
        firstInput.focus();
        firstInput.select();
      }
    }

    async function saveRowEdit(tr) {
      if (!tr || !tr.classList.contains('is-row-editing')) return;

      const rowId = Number(tr.getAttribute('data-id') || 0);
      const nameInput = tr.querySelector('.input-name');
      const emailInput = tr.querySelector('.input-email');
      const contactInput = tr.querySelector('.input-contact');
      const saveBtn = tr.querySelector('.btn-save-row');
      const cancelBtn = tr.querySelector('.btn-cancel-row');

      if (!rowId || !nameInput || !emailInput || !contactInput) return;

      const nameVal = nameInput.value.trim();
      const emailVal = emailInput.value.trim();
      const contactVal = contactInput.value.trim();

      if (saveBtn) saveBtn.disabled = true;
      if (cancelBtn) cancelBtn.disabled = true;

      try {
        const res = await fetch('api/update_member.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify({
            id: rowId,
            name: nameVal,
            email: emailVal,
            contact: contactVal,
            csrf_token: csrfToken
          })
        });

        const data = await res.json();
        if (!res.ok || !data.ok) {
          alert(data.error || 'Could not update row.');
          if (saveBtn) saveBtn.disabled = false;
          if (cancelBtn) cancelBtn.disabled = false;
          return;
        }

        const nameTd = tr.querySelector('.col-name');
        const emailTd = tr.querySelector('.col-email');
        const contactTd = tr.querySelector('.col-contact');
        const actionTd = tr.querySelector('.col-action');

        if (nameTd) nameTd.textContent = data.name;
        if (emailTd) emailTd.textContent = data.email;
        if (contactTd) contactTd.textContent = data.contact;
        if (actionTd) actionTd.innerHTML = actionButtonsHtml();

        tr.classList.remove('is-row-editing');
        delete tr._editOriginal;

        if (dataTable) {
          const rowIndex = dataTable.row(tr).index();
          if (rowIndex !== undefined) {
            const currentRowData = dataTable.row(rowIndex).data();
            currentRowData[1] = escapeHtml(data.name);
            currentRowData[2] = escapeHtml(data.email);
            currentRowData[3] = escapeHtml(data.contact);
            dataTable.row(rowIndex).data(currentRowData).invalidate().draw(false);
          }
        }

        tr.classList.add('is-row-saved');
        setTimeout(() => tr.classList.remove('is-row-saved'), 1200);
      } catch (err) {
        alert('Network error while saving row.');
        if (saveBtn) saveBtn.disabled = false;
        if (cancelBtn) cancelBtn.disabled = false;
      }
    }

    if (tbodyEl) {
      tbodyEl.addEventListener('click', function (e) {
        const tr = e.target.closest('tr');
        if (!tr) return;

        if (e.target.closest('.btn-edit-row')) {
          startRowEdit(tr);
        } else if (e.target.closest('.btn-save-row')) {
          saveRowEdit(tr);
        } else if (e.target.closest('.btn-cancel-row')) {
          cancelRowEdit(tr);
        }
      });

      tbodyEl.addEventListener('keydown', function (e) {
        const tr = e.target.closest('tr.is-row-editing');
        if (!tr) return;

        if (e.key === 'Enter') {
          e.preventDefault();
          saveRowEdit(tr);
        } else if (e.key === 'Escape') {
          e.preventDefault();
          cancelRowEdit(tr);
        }
      });
    }

    async function refreshHomeData() {
      if (isAnyRowEditing()) return;

      try {
        const url = 'api/home_data.php?stage=' + encodeURIComponent(stage) + '&period=' + encodeURIComponent(period);
        const res = await fetch(url, { credentials: 'same-origin' });
        if (!res.ok) return;
        const data = await res.json();

        document.getElementById('totalJoined').textContent = formatInt(data.stage_totals && data.stage_totals.joined);
        document.getElementById('totalRegistered').textContent = formatInt(data.stage_totals && data.stage_totals.registered);
        document.getElementById('totalOnboarding').textContent = formatInt(data.stage_totals && data.stage_totals.onboarding);

        document.getElementById('statStageTotal').textContent = formatInt(data.period_stats && data.period_stats.total);
        document.getElementById('statToday').textContent = formatInt(data.period_stats && data.period_stats.today);
        document.getElementById('statLast7Days').textContent = formatInt(data.period_stats && data.period_stats.last_7_days);
        document.getElementById('statThisMonth').textContent = formatInt(data.period_stats && data.period_stats.this_month);

        const labelText = data.stage_label || '';
        const periodText = String(data.period || '').toUpperCase();
        document.getElementById('stageTableHeading').textContent = labelText + ' (' + periodText + ')';

        renderRows(data.users || []);

        if (statusEl) {
          statusEl.textContent = 'Updated at ' + data.fetched_at;
          statusEl.classList.remove('is-paused');
        }
      } catch (err) {
        if (statusEl) {
          statusEl.textContent = 'Live sync paused (offline)';
          statusEl.classList.add('is-paused');
        }
      }
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', refreshHomeData);
    }

    setInterval(refreshHomeData, 15000);
  });
</script>
<?php
require_once __DIR__ . '/includes/footer.php';