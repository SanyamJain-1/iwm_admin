<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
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
$peerId = isset($_GET['peer_id']) ? (int) $_GET['peer_id'] : 0;

if ($peerId <= 0 || $peerId === $currentUserId) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Invalid peer user.']);
    exit;
}

try {
    $peerStmt = $pdo->prepare('SELECT id FROM users WHERE id = :peer_id LIMIT 1');
    $peerStmt->execute([':peer_id' => $peerId]);
    if (!$peerStmt->fetchColumn()) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Peer user not found.']);
        exit;
    }

    $userLowId = min($currentUserId, $peerId);
    $userHighId = max($currentUserId, $peerId);

    $findStmt = $pdo->prepare(
        'SELECT id
         FROM chat_conversations
         WHERE user_low_id = :user_low_id AND user_high_id = :user_high_id
         LIMIT 1'
    );
    $findStmt->execute([
        ':user_low_id'  => $userLowId,
        ':user_high_id' => $userHighId,
    ]);
    $conversationId = $findStmt->fetchColumn();

    if (!$conversationId) {
        $insertStmt = $pdo->prepare(
            'INSERT INTO chat_conversations (user_low_id, user_high_id)
             VALUES (:user_low_id, :user_high_id)'
        );
        $insertStmt->execute([
            ':user_low_id'  => $userLowId,
            ':user_high_id' => $userHighId,
        ]);
        $conversationId = (int) $pdo->lastInsertId();
    } else {
        $conversationId = (int) $conversationId;
    }

    echo json_encode([
        'ok'              => true,
        'thread_id'       => $conversationId,
        'conversation_id' => $conversationId,
    ]);
} catch (Throwable $e) {
    error_log('chat/threads error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Failed to load chat thread.']);
}