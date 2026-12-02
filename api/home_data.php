<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/user_stats.php';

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

$rows = [];
foreach ($usersList as $member) {
    $fullName = trim((string) ($member['full_name'] ?? '') . ' ' . (string) ($member['last_name'] ?? ''));
    $rows[] = [
        'id'           => (int) $member['id'],
        'name'         => $fullName,
        'email'        => (string) ($member['email'] ?? ''),
        'contact'      => (string) ($member['contact_number'] ?? ''),
        'date_added'   => (string) ($member['date_added'] ?? ''),
    ];
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

echo json_encode([
    'stage'         => $selectedStage,
    'period'        => $selectedPeriod,
    'stage_label'   => $stageLabels[$selectedStage],
    'stage_totals'  => $stageTotals,
    'period_stats'  => $activeStageStats,
    'users'         => $rows,
    'fetched_at'    => date('Y-m-d H:i:s'),
], JSON_UNESCAPED_UNICODE);
