<?php
// Shared session and authorization helpers for the existing PHP pages.
function start_app_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}
function require_role(mysqli $conn, int $role): void {
    start_app_session();
    $id = filter_var($_SESSION['userID'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) {
        header('Location: login.php');
        exit;
    }
    $stmt = $conn->prepare('SELECT roleID FROM users WHERE userID = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    if (!$user) {
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: login.php');
        exit;
    }
    if ((int) $user['roleID'] !== $role) {
        http_response_code(403);
        exit('Access denied.');
    }
}
function sign_in(int $id): void {
    start_app_session();
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['userID'] = $id;
}
function form_token(): string {
    start_app_session();
    return $_SESSION['form_token'] ??= bin2hex(random_bytes(32));
}
function require_form_token(): void {
    $submitted = $_POST['form_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(form_token(), $submitted)) {
        http_response_code(403);
        exit('Invalid form token. Reload the page and try again.');
    }
}
