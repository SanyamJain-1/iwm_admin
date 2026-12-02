<?php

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
require_once __DIR__ . '/../includes/inquiry_stats.php';

$rawFrom = trim((string) ($_GET['from'] ?? ''));
$rawTo = trim((string) ($_GET['to'] ?? ''));
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$selectedSort = strtolower(trim((string) ($_GET['sort'] ?? 'desc'))) === 'asc' ? 'asc' : 'desc';

$fromDateTime = normalize_datetime_input($rawFrom, false);
$toDateTime = normalize_datetime_input($rawTo, true);

if (($rawFrom !== '' && $fromDateTime === null)
    || ($rawTo !== '' && $toDateTime === null)
    || ($fromDateTime !== null && $toDateTime !== null && $fromDateTime > $toDateTime)
) {
    http_response_code(400);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['error' => 'Invalid date filter']);
    exit;
}

$inquiries = get_inquiries($pdo, $fromDateTime, $toDateTime, $searchQuery, $selectedSort);

$repliesByInquiry = [];
if (!empty($inquiries)) {
    $ids = array_map(static fn(array $r): int => (int) $r['id'], $inquiries);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $histStmt = $pdo->prepare(
        "SELECT id, inquiry_id, sent_by, subject, reply_message, sent_at
         FROM inquiry_replies
         WHERE inquiry_id IN ({$placeholders})
         ORDER BY sent_at DESC, id DESC"
    );
    $histStmt->execute($ids);
    foreach ($histStmt->fetchAll() as $hRow) {
        $iid = (int) $hRow['inquiry_id'];
        $repliesByInquiry[$iid][] = [
            'id'            => (int) $hRow['id'],
            'sent_by'       => (string) ($hRow['sent_by'] ?? 'Admin'),
            'subject'       => (string) ($hRow['subject'] ?? ''),
            'reply_message' => (string) ($hRow['reply_message'] ?? ''),
            'sent_at'       => (string) ($hRow['sent_at'] ?? ''),
        ];
    }
}

$rows = [];
foreach ($inquiries as $row) {
    $rowId = (int) $row['id'];
    $history = $repliesByInquiry[$rowId] ?? [];
    if (empty($history) && (!empty($row['reply_message']) || !empty($row['replied_at']))) {
        $history[] = [
            'id'            => 0,
            'sent_by'       => 'Admin',
            'subject'       => 'Re: Inquiry #' . $rowId,
            'reply_message' => (string) ($row['reply_message'] ?? ''),
            'sent_at'       => (string) ($row['replied_at'] ?? ''),
        ];
    }

    $rows[] = [
        'id'              => $rowId,
        'user_id'         => $row['user_id'] !== null ? (int) $row['user_id'] : null,
        'display_name'    => (string) ($row['display_name'] ?? ''),
        'email'           => (string) ($row['email'] ?? ''),
        'phone'           => (string) ($row['phone'] ?? ''),
        'inquiry_content' => (string) ($row['inquiry_content'] ?? ''),
        'reply_message'   => (string) ($row['reply_message'] ?? ''),
        'replied_at'      => $row['replied_at'] !== null ? (string) $row['replied_at'] : null,
        'created_at'      => (string) ($row['created_at'] ?? ''),
        'replies'         => $history,
    ];
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

echo json_encode([
    'count'      => count($rows),
    'inquiries'  => $rows,
    'fetched_at' => date('Y-m-d H:i:s'),
], JSON_UNESCAPED_UNICODE);