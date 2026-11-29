<?php
// Run from CLI: php tests/auth_smoke.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/auth.php';
function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
start_app_session();
$oldSession = session_id();
$oldToken = form_token();
check(strlen($oldToken) === 64, 'CSRF token length');
check(form_token() === $oldToken, 'CSRF token stable during session');
$_POST['form_token'] = $oldToken;
require_form_token();
$_SESSION['cart'] = [1 => 3];
sign_in(2);
check(session_id() !== $oldSession, 'Session ID must rotate at login');
check($_SESSION['userID'] === 2 && !isset($_SESSION['cart']), 'Previous session data must be cleared');
check(form_token() !== $oldToken, 'Form token must rotate at login');
$seed = file_get_contents(__DIR__ . '/../im2_talatrade.sql');
foreach ([1 => 'TalaTrade-Admin-Local!', 2 => 'TalaTrade-Customer-Local!'] as $id => $password) {
    check(preg_match("/\n\($id, '([^']+)', 'Test (?:Admin|Customer)', NULL, NULL, [12]\)/", $seed, $match) === 1, 'Demo account must exist');
    check(password_verify($password, $match[1]), 'Demo password must match hash');
    check(!password_verify('wrong-password', $match[1]), 'Wrong password must fail');
}
foreach (glob(__DIR__ . '/../admin_*.php') as $file) {
    check(str_contains(file_get_contents($file), 'require_role($conn, 1);'), 'Missing admin guard: ' . basename($file));
}
foreach (array_merge(glob(__DIR__ . '/../user_*.php'), array_map(fn($name) => __DIR__ . '/../' . $name, ['shipping.php','payment.php','delivery.php'])) as $file) {
    check(str_contains(file_get_contents($file), 'require_role($conn, 2);'), 'Missing customer guard: ' . basename($file));
}
check(!str_contains(file_get_contents(__DIR__ . '/../signup.php'), 'name="role"'), 'Public role selector must be absent');
session_destroy();
echo "PASS: session rotation, login form token, demo password hashes and page guard source checks.\n";
