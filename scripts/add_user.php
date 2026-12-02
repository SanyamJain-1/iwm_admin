/*

Powershell

php scripts/add_user.php super_admin "StrongPass@123" super
php scripts/add_user.php support_agent "StrongPass@123" support
*/
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

require_once __DIR__ . '/../config/db.php';

$username = trim((string) ($argv[1] ?? ''));
$password = (string) ($argv[2] ?? '');
$role = strtolower(trim((string) ($argv[3] ?? '')));

if ($username === '' || $password === '' || !in_array($role, ['super', 'support'], true)) {
    fwrite(STDERR, "Usage: php scripts/add_user.php <username> <password> <super|support>\n");
    exit(1);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
if ($passwordHash === false) {
    fwrite(STDERR, "Failed to hash password.\n");
    exit(1);
}

$sql = '
    INSERT INTO users (username, password_hash, role)
    VALUES (:username, :password_hash, :role)
    ON DUPLICATE KEY UPDATE
        password_hash = VALUES(password_hash),
        role = VALUES(role)
';

$stmt = $pdo->prepare($sql);
$stmt->execute([
    ':username'      => $username,
    ':password_hash' => $passwordHash,
    ':role'          => $role,
]);

echo "Saved {$role} user '{$username}'.\n";