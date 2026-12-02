<?php
declare(strict_types=1);

function ensure_session_started(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function current_user_role(): string
{
    ensure_session_started();
    $role = strtolower(trim((string) ($_SESSION['role'] ?? 'support')));
    return $role === 'super' ? 'super' : 'support';
}

function is_super_user(): bool
{
    return current_user_role() === 'super';
}

function require_login(): void
{
    ensure_session_started();

    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function require_super_user(bool $isJsonApi = false): void
{
    require_login();

    if (!is_super_user()) {
        if ($isJsonApi) {
            http_response_code(403);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['error' => 'Forbidden: Super user access required']);
            exit;
        }

        http_response_code(403);
        header('Location: inquiry.php');
        exit;
    }
}
