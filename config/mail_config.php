<?php
declare(strict_types=1);

function iwm_mail_secret_key(): string
{
    $envKey = getenv('IWM_MAIL_KEY');
    if (is_string($envKey) && $envKey !== '') {
        return hash('sha256', $envKey, true);
    }

    $localSecretFile = __DIR__ . '/mail_secret.php';
    if (is_file($localSecretFile)) {
        $loaded = require $localSecretFile;
        if (is_string($loaded) && $loaded !== '') {
            return hash('sha256', $loaded, true);
        }
    }

    // Local XAMPP fallback only; set IWM_MAIL_KEY or config/mail_secret.php in real use.
    return hash('sha256', 'change-this-local-iwm-smtp-key', true);
}

function iwm_encrypt_smtp_password(string $plain): string
{
    $key = iwm_mail_secret_key();
    $iv = random_bytes(16);
    $cipher = openssl_encrypt($plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) {
        throw new RuntimeException('Unable to encrypt SMTP password.');
    }

    return base64_encode($iv . $cipher);
}

function iwm_decrypt_smtp_password(?string $encoded): string
{
    if (!is_string($encoded) || $encoded === '') {
        return '';
    }

    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) <= 16) {
        return '';
    }

    $iv = substr($raw, 0, 16);
    $cipher = substr($raw, 16);
    $plain = openssl_decrypt($cipher, 'AES-256-CBC', iwm_mail_secret_key(), OPENSSL_RAW_DATA, $iv);

    return $plain === false ? '' : $plain;
}

function get_smtp_settings(PDO $pdo): array
{
    $defaults = [
        'host'           => '',
        'port'           => 587,
        'encryption'     => 'tls',
        'username'       => '',
        'password_enc'   => null,
        'from_email'     => '',
        'from_name'      => 'IWM Admin',
        'reply_to_email' => '',
        'updated_by'     => null,
        'updated_at'     => null,
    ];

    $stmt = $pdo->query(
        'SELECT host, port, encryption, username, password_enc, from_email, from_name, reply_to_email, updated_by, updated_at
         FROM smtp_settings
         WHERE id = 1
         LIMIT 1'
    );
    $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

    if (!is_array($row)) {
        return $defaults;
    }

    return array_merge($defaults, $row);
}