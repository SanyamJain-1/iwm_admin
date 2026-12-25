<?php

require_once __DIR__ . '/mail_config.php';

function get_static_mail_defaults(): array
{
    $envPass = $_ENV['IWM_SMTP_PASSWORD'] ?? getenv('IWM_SMTP_PASSWORD');

    return [
        'smtp_host'       => 'smtp.gmail.com',
        'smtp_port'       => 587,
        'smtp_encryption' => 'tls',
        'smtp_username'   => 'test@gmail.com',
        'smtp_password'   => is_string($envPass) ? $envPass : '',
        'from_email'      => 'sanyam0021@gmail.com',
        'from_name'       => 'iwm_admin Support',
        'reply_to_email'  => '',
    ];
}

function get_effective_mail_config(?PDO $pdo = null, array $overrides = []): array
{
    $config = get_static_mail_defaults();

    if ($pdo instanceof PDO) {
        try {
            $db = get_smtp_settings($pdo);
            if (!empty($db['host'])) {
                $config['smtp_host'] = (string) $db['host'];
            }
            if (!empty($db['port'])) {
                $config['smtp_port'] = (int) $db['port'];
            }
            if (!empty($db['encryption'])) {
                $config['smtp_encryption'] = (string) $db['encryption'];
            }
            if (!empty($db['username'])) {
                $config['smtp_username'] = (string) $db['username'];
            }
            if (!empty($db['password_enc'])) {
                $decrypted = iwm_decrypt_smtp_password((string) $db['password_enc']);
                if ($decrypted !== '') {
                    $config['smtp_password'] = $decrypted;
                }
            }
            if (!empty($db['from_email'])) {
                $config['from_email'] = (string) $db['from_email'];
            }
            if (!empty($db['from_name'])) {
                $config['from_name'] = (string) $db['from_name'];
            }
            if (!empty($db['reply_to_email'])) {
                $config['reply_to_email'] = (string) $db['reply_to_email'];
            }
        } catch (Throwable $e) {
            error_log('mail.php DB override failed: ' . $e->getMessage());
        }
    }

    return array_merge($config, $overrides);
}

function apply_runtime_mail_config(?PDO $pdo = null, array $overrides = []): array
{
    $config = get_effective_mail_config($pdo, $overrides);

    $smtpHost = trim(preg_replace('/[\r\n]+/', '', (string) $config['smtp_host']) ?? '127.0.0.1');
    $smtpPort = (int) $config['smtp_port'];
    $fromEmail = trim(preg_replace('/[\r\n]+/', '', (string) $config['from_email']) ?? '');

    if ($smtpHost !== '') {
        @ini_set('SMTP', $smtpHost);
    }
    if ($smtpPort > 0) {
        @ini_set('smtp_port', (string) $smtpPort);
    }
    if ($fromEmail !== '' && filter_var($fromEmail, FILTER_VALIDATE_EMAIL) !== false) {
        @ini_set('sendmail_from', $fromEmail);
    }

    return $config;
}