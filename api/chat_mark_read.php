<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_login();

require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '', true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$postedCsrf = (string) ($payload['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
$sessionCsrf = (string) ($_SESSION['csrf_token'] ?? '');
if ($sessionCsrf === '' || !hash_equals($sessionCsrf, $postedCsrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$adminId = (int) ($_SESSION['user_id'] ?? 0);
$threadId = (int) ($payload['thread_id'] ?? 0);
$lastMessageId = max(0, (int) ($payload['last_message_id'] ?? 0));

if ($adminId <= 0 || $threadId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid thread']);
    exit;
}

try {
    if ($lastMessageId === 0) {
        $maxStmt = $pdo->prepare(
            'SELECT COALESCE(MAX(id), 0) FROM chat_messages WHERE sender_id = :thread_id AND recipient_id = :admin_id'
        );
        $maxStmt->execute([':thread_id' => $threadId, ':admin_id' => $adminId]);
        $lastMessageId = (int) $maxStmt->fetchColumn();
    }

    $stmt = $pdo->prepare(
        'INSERT INTO chat_reads (admin_user_id, thread_id, last_read_message_id)
         VALUES (:admin_id, :thread_id, :msg_id)
         ON DUPLICATE KEY UPDATE
           last_read_message_id = GREATEST(last_read_message_id, VALUES(last_read_message_id))'
    );
    $stmt->execute([
        ':admin_id'  => $adminId,
        ':thread_id' => $threadId,
        ':msg_id'    => $lastMessageId,
    ]);

    echo json_encode(['ok' => true, 'thread_id' => $threadId, 'last_read_message_id' => $lastMessageId]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not mark chat as read']);
}