<?php
declare(strict_types=1);

function get_stage_condition(string $stage): string
{
    return match ($stage) {
        'registered' => 'started_registration = 1',
        'onboarding' => "on_onboarding_step IS NOT NULL AND TRIM(on_onboarding_step) <> ''",
        'joined'     => 'is_joined = 1',
        default      => 'is_joined = 1',
    };
}

function get_joined_users_stats(PDO $pdo): array
{
    return get_stage_period_stats($pdo, 'joined');
}

function get_stage_period_stats(PDO $pdo, string $stage): array
{
    $stageCondition = get_stage_condition($stage);

    $sql = "
        SELECT
            COUNT(*) AS total_count,
            SUM(CASE WHEN DATE(date_added) = CURDATE() THEN 1 ELSE 0 END) AS today_count,
            SUM(CASE WHEN date_added >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS last_7_days_count,
            SUM(
                CASE
                    WHEN YEAR(date_added) = YEAR(CURDATE())
                     AND MONTH(date_added) = MONTH(CURDATE())
                    THEN 1 ELSE 0
                END
            ) AS this_month_count
        FROM member_users
        WHERE {$stageCondition}
    ";

    $row = $pdo->query($sql)->fetch();

    return [
        'total'       => (int) ($row['total_count'] ?? 0),
        'today'       => (int) ($row['today_count'] ?? 0),
        'last_7_days' => (int) ($row['last_7_days_count'] ?? 0),
        'this_month'  => (int) ($row['this_month_count'] ?? 0),
    ];
}

function get_funnel_stage_stats(PDO $pdo): array
{
    $sql = "
        SELECT
            SUM(CASE WHEN is_joined = 1 THEN 1 ELSE 0 END) AS joined_total,
            SUM(CASE WHEN started_registration = 1 THEN 1 ELSE 0 END) AS registered_total,
            SUM(
                CASE
                    WHEN on_onboarding_step IS NOT NULL AND TRIM(on_onboarding_step) <> ''
                    THEN 1 ELSE 0
                END
            ) AS onboarding_total
        FROM member_users
    ";

    $row = $pdo->query($sql)->fetch();

    return [
        'joined'     => (int) ($row['joined_total'] ?? 0),
        'registered' => (int) ($row['registered_total'] ?? 0),
        'onboarding' => (int) ($row['onboarding_total'] ?? 0),
    ];
}

function get_recent_joined_users(PDO $pdo, string $period = 'all', int $limit = null): array
{
    return get_recent_users_by_stage($pdo, 'joined', $period, $limit);
}

function get_recent_users_by_stage(
    PDO $pdo,
    string $stage = 'joined',
    string $period = 'all',
    ?int $limit = null
): array {
    $conditions = [get_stage_condition($stage)];

    switch ($period) {
        case 'today':
            $conditions[] = 'DATE(date_added) = CURDATE()';
            break;
        case '7d':
            $conditions[] = 'date_added >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
            break;
        case 'month':
            $conditions[] = 'YEAR(date_added) = YEAR(CURDATE()) AND MONTH(date_added) = MONTH(CURDATE())';
            break;
        case 'all':
        default:
            break;
    }

    $whereSql = 'WHERE ' . implode(' AND ', $conditions);
    $limitSql = '';

    if ($limit !== null) {
        $safeLimit = max(1, min(1000, $limit));
        $limitSql = "LIMIT {$safeLimit}";
    }

    $sql = "
        SELECT
            id,
            full_name,
            last_name,
            email,
            contact_number,
            started_registration,
            is_joined,
            on_onboarding_step,
            date_added
        FROM member_users
        {$whereSql}
        ORDER BY date_added DESC, id DESC
        {$limitSql}
    ";

    return $pdo->query($sql)->fetchAll();
}
