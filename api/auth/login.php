<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');

$data     = get_request_data();
$username = trim((string)($data['username'] ?? ''));
$password = (string)($data['password'] ?? '');
$client   = strtolower(trim((string)($data['client'] ?? 'mobile'))); // 'web' or 'mobile'

if ($username === '' || $password === '') {
    json_response(false, 'Username and password are required.', null, 400);
}

$pdo = get_pdo();
$stmt = $pdo->prepare('SELECT id, full_name, username, password_hash, role, status FROM users WHERE username = ? LIMIT 1');
$stmt->execute([$username]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    json_response(false, 'Invalid username or password.', null, 401);
}

if ($user['status'] !== 'active') {
    json_response(false, 'Your account is disabled. Contact the administrator.', null, 403);
}

if ($client === 'web' && $user['role'] !== 'admin') {
    json_response(false, 'Only administrator accounts can access this portal.', null, 403);
}

if ($client === 'mobile' && $user['role'] !== 'staff') {
    json_response(false, 'Only staff accounts can log in to the mobile app.', null, 403);
}

// Update last_login timestamp
$pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);

$safeUser = [
    'id'        => (int)$user['id'],
    'full_name' => $user['full_name'],
    'username'  => $user['username'],
    'role'      => $user['role'],
    'status'    => $user['status'],
];

if ($client === 'web') {
    start_web_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['role']    = $user['role'];

    json_response(true, 'Login successful.', ['user' => $safeUser]);
}

// Mobile login: issue a random 64-char hex bearer token and store its SHA-256 hash
global $APP_CONFIG;
$ttlHours  = (int)($APP_CONFIG['app']['token_ttl_hours'] ?? 24);
$rawToken  = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $rawToken);
$expiresAt = date('Y-m-d H:i:s', time() + ($ttlHours * 3600));

$stmt = $pdo->prepare('INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)');
$stmt->execute([$user['id'], $tokenHash, $expiresAt]);

json_response(true, 'Login successful.', [
    'token'      => $rawToken,
    'expires_at' => $expiresAt,
    'user'       => $safeUser,
]);