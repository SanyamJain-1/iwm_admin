<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();
require_super_user();

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/user_stats.php';

$allowedPeriods = ['all', 'today', '7d', 'month'];
$selectedPeriod = $_GET['period'] ?? 'all';
if (!in_array($selectedPeriod, $allowedPeriods, true)) {
    $selectedPeriod = 'all';
}

$periodLabels = [
    'all'   => 'All Time',
    'today' => 'Today',
    '7d'    => 'Last 7 Days',
    'month' => 'This Month',
];

$periodFieldMap = [
    'all'   => 'total',
    'today' => 'today',
    '7d'    => 'last_7_days',
    'month' => 'this_month',
];
$activeField = $periodFieldMap[$selectedPeriod];

$joinedStats = get_stage_period_stats($pdo, 'joined');
$registeredStats = get_stage_period_stats($pdo, 'registered');
$onboardingStats = get_stage_period_stats($pdo, 'onboarding');

$filteredTotals = [
    'joined'     => (int) ($joinedStats[$activeField] ?? 0),
    'registered' => (int) ($registeredStats[$activeField] ?? 0),
    'onboarding' => (int) ($onboardingStats[$activeField] ?? 0),
];

$pageTitle = 'Analytics - iwm_admin';
$extraCss = ['assets/css/home.css'];

require_once __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div>
    <h1 class="page-title">User Funnel Analytics</h1>
    <p class="page-subtitle">
      Visual breakdown of users across Joined, Started Registration, and Onboarding steps.
      <span id="chartSyncStatus" class="sync-pill ms-2">Live updates active</span>
    </p>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <button type="button" id="refreshChartsBtn" class="btn btn-sm btn-outline-secondary">Refresh Now</button>
    <div class="btn-group" role="group" aria-label="Filter charts by period">
      <a href="analytics.php?period=all" class="btn btn-sm <?= $selectedPeriod === 'all' ? 'btn-primary' : 'btn-outline-primary' ?>">All</a>
      <a href="analytics.php?period=today" class="btn btn-sm <?= $selectedPeriod === 'today' ? 'btn-primary' : 'btn-outline-primary' ?>">Today</a>
      <a href="analytics.php?period=7d" class="btn btn-sm <?= $selectedPeriod === '7d' ? 'btn-primary' : 'btn-outline-primary' ?>">Last 7 Days</a>
      <a href="analytics.php?period=month" class="btn btn-sm <?= $selectedPeriod === 'month' ? 'btn-primary' : 'btn-outline-primary' ?>">This Month</a>
    </div>
    <a href="home.php?period=<?= urlencode($selectedPeriod) ?>" class="btn btn-sm btn-outline-dark">Back to Dashboard</a>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="stage-card stage-card--joined">
      <span class="stage-pill stage-pill--joined">Stage 1 · <?= htmlspecialchars($periodLabels[$selectedPeriod], ENT_QUOTES, 'UTF-8') ?></span>
      <div class="stat-label">Joined Users</div>
      <div id="kpiJoined" class="stat-value"><?= number_format($filteredTotals['joined']) ?></div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="stage-card stage-card--registered">
      <span class="stage-pill stage-pill--registered">Stage 2 · <?= htmlspecialchars($periodLabels[$selectedPeriod], ENT_QUOTES, 'UTF-8') ?></span>
      <div class="stat-label">Started Registration</div>
      <div id="kpiRegistered" class="stat-value"><?= number_format($filteredTotals['registered']) ?></div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="stage-card stage-card--onboarding">
      <span class="stage-pill stage-pill--onboarding">Stage 3 · <?= htmlspecialchars($periodLabels[$selectedPeriod], ENT_QUOTES, 'UTF-8') ?></span>
      <div class="stat-label">On Onboarding Step</div>
      <div id="kpiOnboarding" class="stat-value"><?= number_format($filteredTotals['onboarding']) ?></div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-lg-7">
    <div class="panel-card h-100">
      <div class="panel-card-header">
        <h2 class="h6 mb-0">Users by Funnel Stage (<?= htmlspecialchars($periodLabels[$selectedPeriod], ENT_QUOTES, 'UTF-8') ?>)</h2>
      </div>
      <div class="panel-card-body">
        <div style="position: relative; height: 320px;">
          <canvas id="stageBarChart"></canvas>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <div class="panel-card h-100">
      <div class="panel-card-header">
        <h2 class="h6 mb-0">Stage Share (<?= htmlspecialchars($periodLabels[$selectedPeriod], ENT_QUOTES, 'UTF-8') ?>)</h2>
      </div>
      <div class="panel-card-body">
        <div style="position: relative; height: 320px;">
          <canvas id="stageDoughnutChart"></canvas>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="panel-card">
  <div class="panel-card-header">
    <h2 class="h6 mb-0">Stage Activity Comparison (Today vs Last 7 Days vs This Month)</h2>
  </div>
  <div class="panel-card-body">
    <div style="position: relative; height: 340px;">
      <canvas id="periodGroupedChart"></canvas>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.6.3/dist/chart.umd.min.js"></script>
<script>
  window.addEventListener('load', function () {
    const period = <?= json_encode($selectedPeriod) ?>;

    const initialTotals = {
      joined: <?= (int) $filteredTotals['joined'] ?>,
      registered: <?= (int) $filteredTotals['registered'] ?>,
      onboarding: <?= (int) $filteredTotals['onboarding'] ?>
    };

    const initialByStage = {
      joined: <?= json_encode($joinedStats) ?>,
      registered: <?= json_encode($registeredStats) ?>,
      onboarding: <?= json_encode($onboardingStats) ?>
    };

    const stageLabels = ['Joined Users', 'Started Registration', 'On Onboarding Step'];
    const stageColors = ['#059669', '#2563eb', '#d97706'];
    const stageSoftColors = ['rgba(5, 150, 105, 0.85)', 'rgba(37, 99, 235, 0.85)', 'rgba(217, 119, 6, 0.85)'];

    const barChart = new Chart(document.getElementById('stageBarChart'), {
      type: 'bar',
      data: {
        labels: stageLabels,
        datasets: [{
          label: 'Users',
          data: [initialTotals.joined, initialTotals.registered, initialTotals.onboarding],
          backgroundColor: stageSoftColors,
          borderColor: stageColors,
          borderWidth: 2,
          borderRadius: 8,
          maxBarThickness: 72
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false }
        },
        scales: {
          y: {
            beginAtZero: true,
            ticks: { precision: 0 }
          }
        }
      }
    });

    const doughnutChart = new Chart(document.getElementById('stageDoughnutChart'), {
      type: 'doughnut',
      data: {
        labels: stageLabels,
        datasets: [{
          data: [initialTotals.joined, initialTotals.registered, initialTotals.onboarding],
          backgroundColor: stageSoftColors,
          borderColor: '#ffffff',
          borderWidth: 3
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        plugins: {
          legend: { position: 'bottom' }
        }
      }
    });

    const periodChart = new Chart(document.getElementById('periodGroupedChart'), {
      type: 'bar',
      data: {
        labels: ['Today', 'Last 7 Days', 'This Month'],
        datasets: [
          {
            label: 'Joined Users',
            data: [
              Number(initialByStage.joined.today || 0),
              Number(initialByStage.joined.last_7_days || 0),
              Number(initialByStage.joined.this_month || 0)
            ],
            backgroundColor: 'rgba(5, 150, 105, 0.85)',
            borderRadius: 6
          },
          {
            label: 'Started Registration',
            data: [
              Number(initialByStage.registered.today || 0),
              Number(initialByStage.registered.last_7_days || 0),
              Number(initialByStage.registered.this_month || 0)
            ],
            backgroundColor: 'rgba(37, 99, 235, 0.85)',
            borderRadius: 6
          },
          {
            label: 'On Onboarding Step',
            data: [
              Number(initialByStage.onboarding.today || 0),
              Number(initialByStage.onboarding.last_7_days || 0),
              Number(initialByStage.onboarding.this_month || 0)
            ],
            backgroundColor: 'rgba(217, 119, 6, 0.85)',
            borderRadius: 6
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'top' }
        },
        scales: {
          y: {
            beginAtZero: true,
            ticks: { precision: 0 }
          }
        }
      }
    });

    const statusEl = document.getElementById('chartSyncStatus');
    const refreshBtn = document.getElementById('refreshChartsBtn');

    async function refreshCharts() {
      try {
        const url = 'api/charts_data.php?period=' + encodeURIComponent(period);
        const res = await fetch(url, { credentials: 'same-origin' });
        if (!res.ok) return;
        const data = await res.json();

        const totalsArr = [
          Number(data.filtered_totals?.joined || 0),
          Number(data.filtered_totals?.registered || 0),
          Number(data.filtered_totals?.onboarding || 0)
        ];

        document.getElementById('kpiJoined').textContent = totalsArr[0].toLocaleString();
        document.getElementById('kpiRegistered').textContent = totalsArr[1].toLocaleString();
        document.getElementById('kpiOnboarding').textContent = totalsArr[2].toLocaleString();

        barChart.data.datasets[0].data = totalsArr;
        barChart.update();

        doughnutChart.data.datasets[0].data = totalsArr;
        doughnutChart.update();

        const s = data.by_stage || {};
        periodChart.data.datasets[0].data = [
          Number(s.joined?.today || 0),
          Number(s.joined?.last_7_days || 0),
          Number(s.joined?.this_month || 0)
        ];
        periodChart.data.datasets[1].data = [
          Number(s.registered?.today || 0),
          Number(s.registered?.last_7_days || 0),
          Number(s.registered?.this_month || 0)
        ];
        periodChart.data.datasets[2].data = [
          Number(s.onboarding?.today || 0),
          Number(s.onboarding?.last_7_days || 0),
          Number(s.onboarding?.this_month || 0)
        ];
        periodChart.update();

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
      refreshBtn.addEventListener('click', refreshCharts);
    }

    setInterval(refreshCharts, 15000);
  });
</script>
<?php
require_once __DIR__ . '/includes/footer.php';