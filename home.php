<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();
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

$pageTitle = 'Home - iwm_admin';
$username = htmlspecialchars((string) ($_SESSION['username'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');

require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h1 class="h3 mb-1">Welcome, <?= $username ?>!</h1>
    <p class="text-muted mb-0">
      Track users across joined, registration started, and onboarding step stages.
      <span id="liveSyncStatus" class="small text-success ms-2">Live updates active</span>
    </p>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <button type="button" id="refreshHomeBtn" class="btn btn-sm btn-outline-secondary">Refresh Now</button>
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
    <a href="home.php?stage=joined&amp;period=<?= urlencode($selectedPeriod) ?>" class="text-decoration-none">
      <div class="card shadow-sm border-0 h-100 <?= $selectedStage === 'joined' ? 'border-start border-4 border-success' : '' ?>">
        <div class="card-body">
          <div class="text-muted small">Joined Users</div>
          <div id="totalJoined" class="fs-3 fw-semibold text-dark mt-1"><?= number_format($stageTotals['joined']) ?></div>
        </div>
      </div>
    </a>
  </div>
  <div class="col-12 col-md-4">
    <a href="home.php?stage=registered&amp;period=<?= urlencode($selectedPeriod) ?>" class="text-decoration-none">
      <div class="card shadow-sm border-0 h-100 <?= $selectedStage === 'registered' ? 'border-start border-4 border-primary' : '' ?>">
        <div class="card-body">
          <div class="text-muted small">Started Registration</div>
          <div id="totalRegistered" class="fs-3 fw-semibold text-dark mt-1"><?= number_format($stageTotals['registered']) ?></div>
        </div>
      </div>
    </a>
  </div>
  <div class="col-12 col-md-4">
    <a href="home.php?stage=onboarding&amp;period=<?= urlencode($selectedPeriod) ?>" class="text-decoration-none">
      <div class="card shadow-sm border-0 h-100 <?= $selectedStage === 'onboarding' ? 'border-start border-4 border-warning' : '' ?>">
        <div class="card-body">
          <div class="text-muted small">On Onboarding Step</div>
          <div id="totalOnboarding" class="fs-3 fw-semibold text-dark mt-1"><?= number_format($stageTotals['onboarding']) ?></div>
        </div>
      </div>
    </a>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card shadow-sm border-0 h-100">
      <div class="card-body">
        <div class="text-muted small">Stage Total</div>
        <div id="statStageTotal" class="fs-4 fw-semibold mt-1"><?= number_format($activeStageStats['total']) ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card shadow-sm border-0 h-100">
      <div class="card-body">
        <div class="text-muted small">Today</div>
        <div id="statToday" class="fs-4 fw-semibold mt-1"><?= number_format($activeStageStats['today']) ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card shadow-sm border-0 h-100">
      <div class="card-body">
        <div class="text-muted small">Last 7 Days</div>
        <div id="statLast7Days" class="fs-4 fw-semibold mt-1"><?= number_format($activeStageStats['last_7_days']) ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card shadow-sm border-0 h-100">
      <div class="card-body">
        <div class="text-muted small">This Month</div>
        <div id="statThisMonth" class="fs-4 fw-semibold mt-1"><?= number_format($activeStageStats['this_month']) ?></div>
      </div>
    </div>
  </div>
</div>

<div class="card shadow-sm border-0">
  <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h2 id="stageTableHeading" class="h6 mb-0">
      <?= htmlspecialchars($stageLabels[$selectedStage], ENT_QUOTES, 'UTF-8') ?>
      (<?= htmlspecialchars(strtoupper($selectedPeriod), ENT_QUOTES, 'UTF-8') ?>)
    </h2>
    <div class="btn-group btn-group-sm" role="group" aria-label="Switch funnel stage">
      <a href="home.php?stage=joined&amp;period=<?= urlencode($selectedPeriod) ?>" class="btn <?= $selectedStage === 'joined' ? 'btn-dark' : 'btn-outline-dark' ?>">Joined</a>
      <a href="home.php?stage=registered&amp;period=<?= urlencode($selectedPeriod) ?>" class="btn <?= $selectedStage === 'registered' ? 'btn-dark' : 'btn-outline-dark' ?>">Started Registration</a>
      <a href="home.php?stage=onboarding&amp;period=<?= urlencode($selectedPeriod) ?>" class="btn <?= $selectedStage === 'onboarding' ? 'btn-dark' : 'btn-outline-dark' ?>">On Onboarding Step</a>
    </div>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table id="membersTable" class="table table-hover align-middle mb-0 w-100">
        <thead class="table-light">
          <tr>
            <th>#</th>
            <th>Name</th>
            <th>Email</th>
            <th>Contact</th>
            <th>Date Added</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($usersList)): ?>
            <?php foreach ($usersList as $member): ?>
              <?php
                $fullName = trim((string) $member['full_name'] . ' ' . (string) $member['last_name']);
              ?>
              <tr>
                <td><?= (int) $member['id'] ?></td>
                <td><?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string) $member['email'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string) $member['contact_number'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string) $member['date_added'], ENT_QUOTES, 'UTF-8') ?></td>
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
    const statusEl = document.getElementById('liveSyncStatus');
    const refreshBtn = document.getElementById('refreshHomeBtn');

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
          { orderable: true, targets: [1, 2, 3] },
          { orderable: false, targets: '_all' }
        ]
      });
    }

    function escapeHtml(value) {
      const div = document.createElement('div');
      div.textContent = value ?? '';
      return div.innerHTML;
    }

    function formatInt(num) {
      return Number(num || 0).toLocaleString();
    }

    function renderRows(users) {
      if (!dataTable) return;

      const currentSearch = dataTable.search();
      const currentPage = dataTable.page();

      dataTable.clear();
      if (users && users.length > 0) {
        const rowsData = users.map((u) => [
          escapeHtml(String(u.id)),
          escapeHtml(u.name),
          escapeHtml(u.email),
          escapeHtml(u.contact),
          escapeHtml(u.date_added)
        ]);
        dataTable.rows.add(rowsData);
      }

      dataTable.search(currentSearch).draw(false);

      const pageInfo = dataTable.page.info();
      if (currentPage < pageInfo.pages) {
        dataTable.page(currentPage).draw('page');
      }
    }

    async function refreshHomeData() {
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
        }
      } catch (err) {
        if (statusEl) {
          statusEl.textContent = 'Live sync paused (offline)';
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
