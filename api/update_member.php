<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/auth.php';
start_auth_session();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

if (!is_super_user()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Forbidden']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput ?: '', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

$csrfToken = (string) ($payload['csrf_token'] ?? '');
$sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $csrfToken)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$userId = (int) ($payload['id'] ?? 0);
$name = trim((string) ($payload['name'] ?? ''));
$email = trim((string) ($payload['email'] ?? ''));
$contact = trim((string) ($payload['contact'] ?? ''));

if ($userId <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid user ID']);
    exit;
}

if ($name === '' || mb_strlen($name) > 120) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Name must be between 1 and 120 characters']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please enter a valid email address']);
    exit;
}

if (!preg_match('/^[0-9+\-\s()]{6,20}$/', $contact)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please enter a valid contact number']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database connection not initialized']);
    exit;
}

$nameParts = preg_split('/\s+/', $name, 2);
$firstName = $nameParts[0] ?? '';
$lastName = $nameParts[1] ?? '';

$tableName = 'member_users';

try {
    $sql = "UPDATE {$tableName}
            SET full_name = :first_name,
                last_name = :last_name,
                email = :email,
                contact_number = :contact
            WHERE id = :id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':first_name' => $firstName,
        ':last_name'  => $lastName,
        ':email'      => $email,
        ':contact'    => $contact,
        ':id'         => $userId,
    ]);

    echo json_encode([
        'ok'      => true,
        'id'      => $userId,
        'name'    => trim($firstName . ' ' . $lastName),
        'email'   => $email,
        'contact' => $contact,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('update_member.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database update failed']);
}