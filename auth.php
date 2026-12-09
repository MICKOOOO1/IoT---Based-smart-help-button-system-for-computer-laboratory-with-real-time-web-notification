<?php
declare(strict_types=1);

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    header('Cache-Control: no-store, private');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => ($path === '' ? '' : $path) . '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
}

function admin_user(): ?array
{
    start_app_session();
    if (!isset($_SESSION['admin_id'], $_SESSION['admin_username'])) {
        return null;
    }
    return ['id' => (int) $_SESSION['admin_id'], 'username' => (string) $_SESSION['admin_username']];
}

function csrf_token(): string
{
    start_app_session();
    return (string) $_SESSION['csrf_token'];
}

function valid_csrf_token(?string $token): bool
{
    return is_string($token) && hash_equals(csrf_token(), $token);
}

function require_admin_page(): void
{
    if (admin_user() === null) {
        header('Location: login.php');
        exit;
    }
}
