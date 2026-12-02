<?php

return [
    'smtp_host'       => 'smtp.gmail.com',
    'smtp_port'       => 587,
    'smtp_encryption' => 'tls',
    'smtp_username'   => 'test@gmail.com',
    'smtp_password'   => (string) ($_ENV['IWM_SMTP_PASSWORD'] ?? getenv('IWM_SMTP_PASSWORD') ?: ''),
    'from_email'      => 'sanyam0021@gmail.com',
    'from_name'       => 'iwm_admin Support',
];

function apply_runtime_mail_config(array $overrides = []): void
{
    $defaults = require __FILE__;
    $config = array_merge($defaults, $overrides);

    $smtpHost = trim(preg_replace('/[\r\n]+/', '', (string) ($config['smtp_host'] ?? '127.0.0.1')) ?? '127.0.0.1');
    $smtpPort = (int) ($config['smtp_port'] ?? 25);
    $fromEmail = trim(preg_replace('/[\r\n]+/', '', (string) ($config['from_email'] ?? 'noreply@iwematch.local')) ?? 'noreply@iwematch.local');

    if ($smtpHost !== '') {
        @ini_set('SMTP', $smtpHost);
    }
    if ($smtpPort > 0) {
        @ini_set('smtp_port', (string) $smtpPort);
    }
    if ($fromEmail !== '' && filter_var($fromEmail, FILTER_VALIDATE_EMAIL) !== false) {
        @ini_set('sendmail_from', $fromEmail);
    }
}
