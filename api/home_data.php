<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';
require_login();
require_super_user();

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/user_stats.php';

$allowedStages = ['joined', 'registered', 'onboarding'];
$stage = $_GET['stage'] ?? 'joined';
if (!in_array($stage, $allowedStages, true)) {
    $stage = 'joined';
}

$allowedPeriods = ['all', 'today', '7d', 'month'];
$period = $_GET['period'] ?? 'all';
if (!in_array($period, $allowedPeriods, true)) {
    $period = 'all';
}

$stageLabels = [
    'joined'     => 'Joined Users',
    'registered' => 'Started Registration',
    'onboarding' => 'On Onboarding Step',
];

try {
    $stageTotals = get_funnel_stage_stats($pdo);
    $periodStats = get_stage_period_stats($pdo, $stage);
    $rawUsers = get_recent_users_by_stage($pdo, $stage, $period);

    $users = array_map(static function (array $row): array {
        $fullName = trim((string) ($row['full_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
        return [
            'id'         => (int) ($row['id'] ?? 0),
            'name'       => $fullName,
            'email'      => (string) ($row['email'] ?? ''),
            'contact'    => (string) ($row['contact_number'] ?? ''),
            'date_added' => (string) ($row['date_added'] ?? ''),
        ];
    }, $rawUsers);

    echo json_encode([
        'stage'        => $stage,
        'stage_label'  => $stageLabels[$stage],
        'period'       => $period,
        'stage_totals' => $stageTotals,
        'period_stats' => $periodStats,
        'users'        => $users,
        'fetched_at'   => date('h:i:s A'),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch home records']);
}