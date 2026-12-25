<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_login();

require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$adminId = (int) ($_SESSION['user_id'] ?? 0);
if ($adminId <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$sinceId = isset($_GET['since_id']) ? max(0, (int) $_GET['since_id']) : 0;

try {
    // Per-thread unread counts for incoming messages not yet marked read by this admin
    $sql = "
        SELECT
            m.sender_id AS thread_id,
            COUNT(*) AS unread_count,
            MAX(m.id) AS latest_message_id
        FROM chat_messages m
        LEFT JOIN chat_reads r
            ON r.admin_user_id = :admin_id_join
           AND r.thread_id = m.sender_id
        WHERE m.recipient_id = :admin_id_where
          AND m.id > COALESCE(r.last_read_message_id, 0)
        GROUP BY m.sender_id
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':admin_id_join'  => $adminId,
        ':admin_id_where' => $adminId,
    ]);
    $threads = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalUnread = 0;
    $threadMap = [];
    foreach ($threads as $row) {
        $tid = (int) $row['thread_id'];
        $cnt = (int) $row['unread_count'];
        $totalUnread += $cnt;
        $threadMap[$tid] = [
            'unread_count'      => $cnt,
            'latest_message_id' => (int) $row['latest_message_id'],
        ];
    }

  $alertSql = "
    SELECT
        m.id,
        m.sender_id,
        COALESCE(NULLIF(TRIM(u.username), ''), CONCAT('User #', m.sender_id)) AS sender_name,
        m.body,
        m.created_at
    FROM chat_messages m
    LEFT JOIN users u ON u.id = m.sender_id
    LEFT JOIN chat_reads r
        ON r.admin_user_id = :admin_id_join
       AND r.thread_id = m.sender_id
    WHERE m.recipient_id = :admin_id_where
      AND m.id > COALESCE(r.last_read_message_id, 0)
      AND m.id > :since_id
    ORDER BY m.id DESC
    LIMIT 1
";
    $alertStmt = $pdo->prepare($alertSql);
    $alertStmt->execute([
        ':admin_id_join'  => $adminId,
        ':admin_id_where' => $adminId,
        ':since_id'       => $sinceId,
    ]);
    $latestAlert = $alertStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    echo json_encode([
        'ok'           => true,
        'total_unread' => $totalUnread,
        'threads'      => $threadMap,
        'latest_alert' => $latestAlert,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('chat_notifications.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to load chat notifications']);
}