<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';
require_login();
require_super_user();

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/user_stats.php';

$allowedPeriods = ['all', 'today', '7d', 'month'];
$period = $_GET['period'] ?? 'all';
if (!in_array($period, $allowedPeriods, true)) {
    $period = 'all';
}

$periodFieldMap = [
    'all'   => 'total',
    'today' => 'today',
    '7d'    => 'last_7_days',
    'month' => 'this_month',
];
$field = $periodFieldMap[$period];

try {
    $byStage = [
        'joined'     => get_stage_period_stats($pdo, 'joined'),
        'registered' => get_stage_period_stats($pdo, 'registered'),
        'onboarding' => get_stage_period_stats($pdo, 'onboarding'),
    ];

    $filteredTotals = [
        'joined'     => (int) ($byStage['joined'][$field] ?? 0),
        'registered' => (int) ($byStage['registered'][$field] ?? 0),
        'onboarding' => (int) ($byStage['onboarding'][$field] ?? 0),
    ];

    echo json_encode([
        'period'          => $period,
        'filtered_totals' => $filteredTotals,
        'by_stage'        => $byStage,
        'fetched_at'      => date('h:i:s A'),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to load chart statistics']);
}