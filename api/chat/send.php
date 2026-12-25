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

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $rawBody = file_get_contents('php://input');
    $payload = json_decode((string) $rawBody, true);
    if (!is_array($payload)) {
        $payload = [];
    }
} else {
    $payload = $_POST;
}

$peerId = isset($payload['peer_id']) ? (int) $payload['peer_id'] : 0;
$threadId = isset($payload['thread_id']) ? (int) $payload['thread_id'] : 0;
$messageText = trim((string) ($payload['message'] ?? $payload['body'] ?? ''));

$hasFile = isset($_FILES['attachment'])
    && is_array($_FILES['attachment'])
    && (int) ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

if ($peerId <= 0 || $peerId === $currentUserId) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Invalid recipient user.']);
    exit;
}

if ($messageText === '' && !$hasFile) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Enter a message or attach a file.']);
    exit;
}

$attachmentPath = null;
$attachmentType = null;
$attachmentName = null;

if ($hasFile) {
    $fileErr = (int) $_FILES['attachment']['error'];
    if ($fileErr !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'File upload failed (code ' . $fileErr . ').']);
        exit;
    }

    $tmpName = (string) $_FILES['attachment']['tmp_name'];
    $origName = basename((string) $_FILES['attachment']['name']);
    $fileSize = (int) $_FILES['attachment']['size'];
    $maxBytes = 25 * 1024 * 1024;

    if ($fileSize <= 0 || $fileSize > $maxBytes) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Attachment must be between 1 byte and 25 MB.']);
        exit;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmpName);

    $allowedMap = [
        'image/jpeg' => ['type' => 'image', 'ext' => 'jpg'],
        'image/png'  => ['type' => 'image', 'ext' => 'png'],
        'image/gif'  => ['type' => 'image', 'ext' => 'gif'],
        'image/webp' => ['type' => 'image', 'ext' => 'webp'],
        'video/mp4'  => ['type' => 'video', 'ext' => 'mp4'],
        'video/webm' => ['type' => 'video', 'ext' => 'webm'],
        'video/ogg'  => ['type' => 'video', 'ext' => 'ogv'],
        'application/pdf' => ['type' => 'file', 'ext' => 'pdf'],
        'text/plain'      => ['type' => 'file', 'ext' => 'txt'],
        'application/zip' => ['type' => 'file', 'ext' => 'zip'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['type' => 'file', 'ext' => 'docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['type' => 'file', 'ext' => 'xlsx'],
    ];

    if (!isset($allowedMap[$mime])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Unsupported file type: ' . $mime]);
        exit;
    }

    $uploadDir = dirname(__DIR__, 2) . '/uploads/chat';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Upload directory could not be created.']);
        exit;
    }

    $ext = $allowedMap[$mime]['ext'];
    $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = $uploadDir . '/' . $storedName;

    if (!move_uploaded_file($tmpName, $destPath)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Failed to save uploaded file.']);
        exit;
    }

    $attachmentPath = 'uploads/chat/' . $storedName;
    $attachmentType = $allowedMap[$mime]['type'];
    $attachmentName = $origName !== '' ? $origName : $storedName;
}

try {
    $peerStmt = $pdo->prepare('SELECT id FROM users WHERE id = :peer_id LIMIT 1');
    $peerStmt->execute([':peer_id' => $peerId]);
    if (!$peerStmt->fetchColumn()) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Recipient user not found.']);
        exit;
    }

    $userLowId = min($currentUserId, $peerId);
    $userHighId = max($currentUserId, $peerId);

    $pdo->beginTransaction();

    $conversationId = 0;

    if ($threadId > 0) {
        $checkConv = $pdo->prepare(
            'SELECT id
             FROM chat_conversations
             WHERE id = :id AND user_low_id = :user_low_id AND user_high_id = :user_high_id
             LIMIT 1'
        );
        $checkConv->execute([
            ':id'           => $threadId,
            ':user_low_id'  => $userLowId,
            ':user_high_id' => $userHighId,
        ]);
        $foundId = $checkConv->fetchColumn();
        if ($foundId) {
            $conversationId = (int) $foundId;
        }
    }

    if ($conversationId <= 0) {
        $findConv = $pdo->prepare(
            'SELECT id
             FROM chat_conversations
             WHERE user_low_id = :user_low_id AND user_high_id = :user_high_id
             LIMIT 1'
        );
        $findConv->execute([
            ':user_low_id'  => $userLowId,
            ':user_high_id' => $userHighId,
        ]);
        $existingId = $findConv->fetchColumn();

        if ($existingId) {
            $conversationId = (int) $existingId;
        } else {
            $insertConv = $pdo->prepare(
                'INSERT INTO chat_conversations (user_low_id, user_high_id)
                 VALUES (:user_low_id, :user_high_id)'
            );
            $insertConv->execute([
                ':user_low_id'  => $userLowId,
                ':user_high_id' => $userHighId,
            ]);
            $conversationId = (int) $pdo->lastInsertId();
        }
    }

    $insertMsg = $pdo->prepare(
        'INSERT INTO chat_messages
            (conversation_id, sender_id, recipient_id, body, attachment_path, attachment_type, attachment_name)
         VALUES
            (:conversation_id, :sender_id, :recipient_id, :body, :attachment_path, :attachment_type, :attachment_name)'
    );
    $insertMsg->execute([
        ':conversation_id' => $conversationId,
        ':sender_id'       => $currentUserId,
        ':recipient_id'    => $peerId,
        ':body'            => $messageText,
        ':attachment_path' => $attachmentPath,
        ':attachment_type' => $attachmentType,
        ':attachment_name' => $attachmentName,
    ]);

    $newMessageId = (int) $pdo->lastInsertId();

    $typingCol = ($currentUserId === $userLowId) ? 'user_low_typing_at' : 'user_high_typing_at';
    $touchConv = $pdo->prepare(
        "UPDATE chat_conversations
         SET last_message_id = :last_message_id, {$typingCol} = NULL, updated_at = CURRENT_TIMESTAMP
         WHERE id = :id"
    );
    $touchConv->execute([
        ':last_message_id' => $newMessageId,
        ':id'              => $conversationId,
    ]);

    $selectMsg = $pdo->prepare(
        'SELECT id, conversation_id, sender_id, recipient_id, body,
                attachment_path, attachment_type, attachment_name, read_at, created_at
         FROM chat_messages
         WHERE id = :id
         LIMIT 1'
    );
    $selectMsg->execute([':id' => $newMessageId]);
    $savedRow = $selectMsg->fetch(PDO::FETCH_ASSOC) ?: [];

    $pdo->commit();

    $savedRow['message'] = (string) ($savedRow['body'] ?? $messageText);
    $savedRow['body'] = (string) ($savedRow['body'] ?? $messageText);

    echo json_encode([
        'ok'              => true,
        'thread_id'       => $conversationId,
        'conversation_id' => $conversationId,
        'message_row'     => $savedRow,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($attachmentPath !== null) {
        $fullDisk = dirname(__DIR__, 2) . '/' . $attachmentPath;
        if (is_file($fullDisk)) {
            @unlink($fullDisk);
        }
    }
    error_log('chat/send error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Failed to send message.']);
}