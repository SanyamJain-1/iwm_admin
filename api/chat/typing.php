<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Unauthorized.']);
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';

$currentUserId = (int) $_SESSION['user_id'];
$raw = file_get_contents('php://input');
$data = json_decode((string) $raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$conversationId = isset($data['thread_id']) ? (int) $data['thread_id'] : 0;
$isTyping = !empty($data['typing']);

if ($conversationId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Invalid thread_id.']);
    exit;
}

try {
    $stmt = $pdo->prepare(
        'SELECT id, user_low_id, user_high_id
         FROM chat_conversations
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $conversationId]);
    $conv = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$conv) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Conversation not found.']);
        exit;
    }

    $lowId = (int) $conv['user_low_id'];
    $highId = (int) $conv['user_high_id'];

    if ($currentUserId !== $lowId && $currentUserId !== $highId) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Forbidden.']);
        exit;
    }

    $col = ($currentUserId === $lowId) ? 'user_low_typing_at' : 'user_high_typing_at';
    $sql = $isTyping
        ? "UPDATE chat_conversations SET {$col} = CURRENT_TIMESTAMP WHERE id = :id"
        : "UPDATE chat_conversations SET {$col} = NULL WHERE id = :id";

    $upd = $pdo->prepare($sql);
    $upd->execute([':id' => $conversationId]);

    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    error_log('chat/typing error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Failed to update typing state.']);
}