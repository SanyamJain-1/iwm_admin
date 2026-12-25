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
$conversationId = isset($_GET['thread_id']) ? (int) $_GET['thread_id'] : (isset($_GET['conversation_id']) ? (int) $_GET['conversation_id'] : 0);
$afterId = isset($_GET['after_id']) ? max(0, (int) $_GET['after_id']) : 0;
$beforeId = isset($_GET['before_id']) ? max(0, (int) $_GET['before_id']) : 0;
$pageLimit = 100;

if ($conversationId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Valid thread_id is required.']);
    exit;
}

try {
    $convStmt = $pdo->prepare(
        'SELECT id, user_low_id, user_high_id, user_low_typing_at, user_high_typing_at
         FROM chat_conversations
         WHERE id = :id
         LIMIT 1'
    );
    $convStmt->execute([':id' => $conversationId]);
    $conv = $convStmt->fetch(PDO::FETCH_ASSOC);

    if (!$conv) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Conversation not found.']);
        exit;
    }

    $userLowId = (int) $conv['user_low_id'];
    $userHighId = (int) $conv['user_high_id'];
    if ($currentUserId !== $userLowId && $currentUserId !== $userHighId) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Forbidden.']);
        exit;
    }

    $hasMore = false;
    $oldestId = null;

    if ($afterId > 0) {
        $msgStmt = $pdo->prepare(
            'SELECT id, conversation_id, sender_id, recipient_id, body,
                    attachment_path, attachment_type, attachment_name, read_at, created_at
             FROM chat_messages
             WHERE conversation_id = :conversation_id AND id > :after_id
             ORDER BY id ASC'
        );
        $msgStmt->execute([
            ':conversation_id' => $conversationId,
            ':after_id'        => $afterId,
        ]);
        $messages = $msgStmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($beforeId > 0) {
        $msgStmt = $pdo->prepare(
            "SELECT id, conversation_id, sender_id, recipient_id, body,
                    attachment_path, attachment_type, attachment_name, read_at, created_at
             FROM chat_messages
             WHERE conversation_id = :conversation_id AND id < :before_id
             ORDER BY id DESC
             LIMIT {$pageLimit}"
        );
        $msgStmt->execute([
            ':conversation_id' => $conversationId,
            ':before_id'       => $beforeId,
        ]);
        $messages = array_reverse($msgStmt->fetchAll(PDO::FETCH_ASSOC));

        if (!empty($messages)) {
            $oldestId = (int) $messages[0]['id'];
            $moreStmt = $pdo->prepare(
                'SELECT 1
                 FROM chat_messages
                 WHERE conversation_id = :conversation_id AND id < :oldest_id
                 LIMIT 1'
            );
            $moreStmt->execute([
                ':conversation_id' => $conversationId,
                ':oldest_id'       => $oldestId,
            ]);
            $hasMore = (bool) $moreStmt->fetchColumn();
        }
    } else {
        $msgStmt = $pdo->prepare(
            "SELECT id, conversation_id, sender_id, recipient_id, body,
                    attachment_path, attachment_type, attachment_name, read_at, created_at
             FROM chat_messages
             WHERE conversation_id = :conversation_id
             ORDER BY id DESC
             LIMIT {$pageLimit}"
        );
        $msgStmt->execute([':conversation_id' => $conversationId]);
        $messages = array_reverse($msgStmt->fetchAll(PDO::FETCH_ASSOC));

        if (!empty($messages)) {
            $oldestId = (int) $messages[0]['id'];
            $moreStmt = $pdo->prepare(
                'SELECT 1
                 FROM chat_messages
                 WHERE conversation_id = :conversation_id AND id < :oldest_id
                 LIMIT 1'
            );
            $moreStmt->execute([
                ':conversation_id' => $conversationId,
                ':oldest_id'       => $oldestId,
            ]);
            $hasMore = (bool) $moreStmt->fetchColumn();
        }
    }

    foreach ($messages as &$row) {
        $row['message'] = (string) ($row['body'] ?? '');
    }
    unset($row);

    $markRead = $pdo->prepare(
        'UPDATE chat_messages
         SET read_at = CURRENT_TIMESTAMP
         WHERE conversation_id = :conversation_id
           AND recipient_id = :recipient_id
           AND read_at IS NULL'
    );
    $markRead->execute([
        ':conversation_id' => $conversationId,
        ':recipient_id'    => $currentUserId,
    ]);

    $peerId = ($currentUserId === $userLowId) ? $userHighId : $userLowId;
    $peerTypingCol = ($peerId === $userLowId) ? 'user_low_typing_at' : 'user_high_typing_at';
    $typingCheck = $pdo->prepare(
        "SELECT 1
         FROM chat_conversations
         WHERE id = :id
           AND {$peerTypingCol} IS NOT NULL
           AND TIMESTAMPDIFF(SECOND, {$peerTypingCol}, CURRENT_TIMESTAMP) <= 4
         LIMIT 1"
    );
    $typingCheck->execute([':id' => $conversationId]);
    $peerTyping = (bool) $typingCheck->fetchColumn();

    $unreadStmt = $pdo->prepare(
        'SELECT sender_id, COUNT(*) AS unread_count
         FROM chat_messages
         WHERE recipient_id = :recipient_id AND read_at IS NULL
         GROUP BY sender_id'
    );
    $unreadStmt->execute([':recipient_id' => $currentUserId]);
    $unreadCounts = [];
    foreach ($unreadStmt->fetchAll(PDO::FETCH_ASSOC) as $uRow) {
        $unreadCounts[(int) $uRow['sender_id']] = (int) $uRow['unread_count'];
    }

    echo json_encode([
        'ok'              => true,
        'thread_id'       => $conversationId,
        'conversation_id' => $conversationId,
        'messages'        => $messages,
        'has_more'        => $hasMore,
        'oldest_id'       => $oldestId,
        'peer_typing'     => $peerTyping,
        'unread_counts'   => $unreadCounts,
    ]);
} catch (Throwable $e) {
    error_log('chat/messages error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Failed to load messages.']);
}