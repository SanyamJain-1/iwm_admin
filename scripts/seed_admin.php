<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/../config/db.php'; // Adjust path if placed in project root: __DIR__ . '/config/db.php'

$username = trim((string) ($argv[1] ?? 'sanyam'));
$plainPassword = (string) ($argv[2] ?? 'ChangeMe@2026');

if ($username === '' || strlen($plainPassword) < 8) {
    fwrite(STDERR, "Usage: php seed_admin.php <username> <password_min_8_chars>\n");
    exit(1);
}

$hash = password_hash($plainPassword, PASSWORD_DEFAULT);

if ($hash === false) {
    fwrite(STDERR, "Failed to generate password hash.\n");
    exit(1);
}

try {
    $stmt = $pdo->prepare(
        'INSERT INTO users (username, password_hash) VALUES (:username, :hash)'
    );
    $stmt->execute([
        'username' => $username,
        'hash'     => $hash,
    ]);

    echo "User '{$username}' created successfully.\n";
} catch (PDOException $e) {
    if ((int) $e->getCode() === 23000) {
        fwrite(STDERR, "Error: Username '{$username}' already exists.\n");
        exit(1);
    }

    error_log('Provisioning failed: ' . $e->getMessage());
    fwrite(STDERR, "Database error while creating user.\n");
    exit(1);
}
