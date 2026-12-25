<?php

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/mail.php';

function normalize_datetime_input(?string $raw, bool $isEndOfRange = false): ?string
{
    $value = trim((string) ($raw ?? ''));
    if ($value === '') {
        return null;
    }

    $value = str_replace('T', ' ', $value);

    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value) === 1) {
        $value .= $isEndOfRange ? ':59' : ':00';
    }

    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);
    if ($dt === false || $dt->format('Y-m-d H:i:s') !== $value) {
        return null;
    }

    return $value;
}

function normalize_inquiry_sort(string $sort): string
{
    return strtolower(trim($sort)) === 'asc' ? 'ASC' : 'DESC';
}

function get_inquiries(
    PDO $pdo,
    ?string $fromDateTime = null,
    ?string $toDateTime = null,
    string $search = '',
    string $sort = 'desc'
): array {
    $conditions = [];
    $params = [];

    if ($fromDateTime !== null) {
        $conditions[] = 'i.created_at >= :from_dt';
        $params[':from_dt'] = $fromDateTime;
    }

    if ($toDateTime !== null) {
        $conditions[] = 'i.created_at <= :to_dt';
        $params[':to_dt'] = $toDateTime;
    }

    $trimmedSearch = trim($search);
    if ($trimmedSearch !== '') {
        $likeTerm = '%' . $trimmedSearch . '%';
        $conditions[] = '(
            CAST(COALESCE(i.user_id, 0) AS CHAR) LIKE :q_uid
            OR COALESCE(NULLIF(TRIM(CONCAT(COALESCE(m.full_name, \'\'), \' \', COALESCE(m.last_name, \'\'))), \'\'), COALESCE(i.user_name, \'\')) LIKE :q_name
            OR COALESCE(NULLIF(i.email, \'\'), COALESCE(m.email, \'\')) LIKE :q_email
            OR COALESCE(NULLIF(i.phone, \'\'), COALESCE(m.contact_number, \'\')) LIKE :q_phone
            OR i.inquiry_content LIKE :q_content
        )';
        $params[':q_uid'] = $likeTerm;
        $params[':q_name'] = $likeTerm;
        $params[':q_email'] = $likeTerm;
        $params[':q_phone'] = $likeTerm;
        $params[':q_content'] = $likeTerm;
    }

    $whereSql = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';
    $direction = normalize_inquiry_sort($sort);

    $sql = "
        SELECT
            i.id,
            i.user_id,
            COALESCE(
                NULLIF(TRIM(CONCAT(COALESCE(m.full_name, ''), ' ', COALESCE(m.last_name, ''))), ''),
                i.user_name,
                'Guest'
            ) AS display_name,
            COALESCE(NULLIF(i.email, ''), m.email, '') AS email,
            COALESCE(NULLIF(i.phone, ''), m.contact_number, '') AS phone,
            i.inquiry_content,
            i.reply_message,
            i.replied_at,
            i.created_at
        FROM inquiry i
        LEFT JOIN member_users m ON m.id = i.user_id
        {$whereSql}
        ORDER BY i.created_at {$direction}, i.id {$direction}
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function get_inquiry_by_id(PDO $pdo, int $inquiryId): ?array
{
    $sql = "
        SELECT
            i.id,
            i.user_id,
            COALESCE(
                NULLIF(TRIM(CONCAT(COALESCE(m.full_name, ''), ' ', COALESCE(m.last_name, ''))), ''),
                i.user_name,
                'Guest'
            ) AS display_name,
            COALESCE(NULLIF(i.email, ''), m.email, '') AS email,
            COALESCE(NULLIF(i.phone, ''), m.contact_number, '') AS phone,
            i.inquiry_content,
            i.reply_message,
            i.replied_at,
            i.created_at
        FROM inquiry i
        LEFT JOIN member_users m ON m.id = i.user_id
        WHERE i.id = :id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':id', $inquiryId, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch();

    return $row !== false ? $row : null;
}

function get_inquiry_replies(PDO $pdo, int $inquiryId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, inquiry_id, sent_by, subject, reply_message, sent_at
         FROM inquiry_replies
         WHERE inquiry_id = :inquiry_id
         ORDER BY sent_at DESC, id DESC'
    );
    $stmt->bindValue(':inquiry_id', $inquiryId, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

function send_inquiry_reply(
    PDO $pdo,
    int $inquiryId,
    string $subject,
    string $replyBody,
    string $adminName,
    array $mailOverrides = []
): array {
    $inquiry = get_inquiry_by_id($pdo, $inquiryId);
    if ($inquiry === null) {
        return ['ok' => false, 'message' => 'Inquiry record not found.'];
    }

    $recipientEmail = trim((string) ($inquiry['email'] ?? ''));
    if ($recipientEmail === '' || filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) === false) {
        return ['ok' => false, 'message' => 'This inquiry does not have a valid email address.'];
    }

    $cleanSubject = trim(preg_replace('/[\r\n]+/', ' ', $subject) ?? '');
    if ($cleanSubject === '') {
        $cleanSubject = 'Re: Inquiry #' . $inquiryId;
    }

    $cleanBody = trim($replyBody);
    if ($cleanBody === '') {
        return ['ok' => false, 'message' => 'Please write a reply message before sending.'];
    }

    $baseConfig = function_exists('get_effective_mail_config')
        ? get_effective_mail_config($pdo)
        : (function_exists('get_static_mail_defaults') ? get_static_mail_defaults() : []);

    if (!is_array($baseConfig)) {
        $baseConfig = [];
    }

    $config = array_merge($baseConfig, $mailOverrides);

    $fromEmail = trim((string) ($config['from_email'] ?? 'sanyam0021@gmail.com'));
    if ($fromEmail === '' || filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
        $fromEmail = 'sanyam0021@gmail.com';
    }

    $fromName = trim(preg_replace('/[\r\n]+/', ' ', (string) ($config['from_name'] ?? 'iwm_admin Support')) ?? 'iwm_admin Support');
    if ($fromName === '') {
        $fromName = 'iwm_admin Support';
    }

    $replyToEmail = trim((string) ($config['reply_to_email'] ?? ''));
    if ($replyToEmail === '' || filter_var($replyToEmail, FILTER_VALIDATE_EMAIL) === false) {
        $replyToEmail = $fromEmail;
    }

    $recipientName = trim(preg_replace('/[\r\n]+/', ' ', (string) ($inquiry['display_name'] ?? 'User')) ?? 'User');
    $safeAdmin = trim(preg_replace('/[\r\n]+/', ' ', $adminName) ?? 'Admin');

    $messageText = "Hello {$recipientName},\n\n"
        . "{$cleanBody}\n\n"
        . "---\n"
        . "Original Inquiry ({$inquiry['created_at']}):\n"
        . "{$inquiry['inquiry_content']}\n\n"
        . "Regards,\n"
        . $safeAdmin;

    $smtpHost = trim((string) ($config['smtp_host'] ?? 'smtp.gmail.com'));
    if ($smtpHost === '') {
        $smtpHost = 'smtp.gmail.com';
    }

    $smtpPort = (int) ($config['smtp_port'] ?? 587);
    if ($smtpPort <= 0) {
        $smtpPort = 587;
    }

    $smtpEncryption = strtolower(trim((string) ($config['smtp_encryption'] ?? 'tls')));
    $smtpUsername = trim((string) ($config['smtp_username'] ?? ''));
    if ($smtpUsername === '') {
        $smtpUsername = $fromEmail;
    }
    $smtpPassword = (string) ($config['smtp_password'] ?? '');

    if ($smtpUsername === '' || $smtpPassword === '') {
        return [
            'ok'      => false,
            'message' => 'SMTP authentication requires both a username and a Google App Password in SMTP Settings.',
        ];
    }

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $smtpHost;
        $mail->Port       = $smtpPort;
        $mail->CharSet    = 'UTF-8';
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUsername;
        $mail->Password   = $smtpPassword;
        $mail->SMTPSecure = ($smtpEncryption === 'ssl')
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;

        $mail->setFrom($fromEmail, $fromName);
        $mail->addReplyTo($replyToEmail, $fromName);
        $mail->addAddress($recipientEmail, $recipientName);

        $mail->isHTML(false);
        $mail->Subject = $cleanSubject;
        $mail->Body    = $messageText;

        $mail->send();
    } catch (Exception $e) {
        return [
            'ok'      => false,
            'message' => 'Mailer Error: ' . $mail->ErrorInfo,
        ];
    }

    $update = $pdo->prepare(
        'UPDATE inquiry SET reply_message = :reply_message, replied_at = NOW() WHERE id = :id'
    );
    $update->execute([
        ':reply_message' => $cleanBody,
        ':id'            => $inquiryId,
    ]);

    $insertHistory = $pdo->prepare(
        'INSERT INTO inquiry_replies (inquiry_id, sent_by, subject, reply_message, sent_at)
         VALUES (:inquiry_id, :sent_by, :subject, :reply_message, NOW())'
    );
    $insertHistory->execute([
        ':inquiry_id'    => $inquiryId,
        ':sent_by'       => $safeAdmin !== '' ? $safeAdmin : 'Admin',
        ':subject'       => $cleanSubject,
        ':reply_message' => $cleanBody,
    ]);

    return [
        'ok'      => true,
        'message' => "Reply sent from {$fromEmail} to {$recipientEmail}.",
    ];
}