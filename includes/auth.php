<?php

function start_auth_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function is_logged_in(): bool
{
    start_auth_session();
    return !empty($_SESSION['user_id']) || !empty($_SESSION['username']);
}

function get_user_role(): string
{
    start_auth_session();
    $rawRole = $_SESSION['role']
        ?? $_SESSION['user_role']
        ?? $_SESSION['admin_role']
        ?? 'support';

    return strtolower(trim((string) $rawRole));
}

function is_super_user(): bool
{
    $superRoles = [
        'super',
        'super_user',
        'super user',
        'superadmin',
        'super_admin',
        'admin',
    ];

    return in_array(get_user_role(), $superRoles, true);
}

function is_support_user(): bool
{
    $supportRoles = [
        'support',
        'support_user',
        'support user',
    ];

    return in_array(get_user_role(), $supportRoles, true);
}

function get_default_dashboard_page(?string $role = null): string
{
    $normalizedRole = strtolower(trim((string) ($role ?? get_user_role())));

    if (in_array($normalizedRole, ['support', 'support_user', 'support user'], true)) {
        return 'inquiries.php';
    }

    return 'home.php';
}

function redirect_by_role(?string $role = null): void
{
    $target = get_default_dashboard_page($role);
    header('Location: ' . $target);
    exit;
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: index.php');
        exit;
    }
}

function require_super_user(): void
{
    require_login();
    if (!is_super_user()) {
        http_response_code(403);
        echo 'Access denied: super user privileges required.';
        exit;
    }
}

function get_csrf_token(): string
{
    start_auth_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}