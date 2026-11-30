<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');
require_auth('admin');

$data     = get_request_data();
$id       = (int)($data['id'] ?? 0);
$fullName = trim((string)($data['full_name'] ?? ''));
$username = trim((string)($data['username'] ?? ''));
$password = (string)($data['password'] ?? '');
$role     = (string)($data['role'] ?? 'staff');

if ($fullName === '' || $username === '') {
    json_response(false, 'Full name and username are required.', null, 400);
}
if (!in_array($role, ['admin', 'staff'], true)) {
    json_response(false, 'Role must be admin or staff.', null, 400);
}
if ($id === 0 && strlen($password) < 6) {
    json_response(false, 'Password must be at least 6 characters.', null, 400);
}
if ($id > 0 && $password !== '' && strlen($password) < 6) {
    json_response(false, 'New password must be at least 6 characters.', null, 400);
}

$pdo = get_pdo();

$dup = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1');
$dup->execute([$username, $id]);
if ($dup->fetch()) {
    json_response(false, 'Username already exists.', null, 409);
}

if ($id === 0) {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO users (full_name, username, password_hash, role, status) VALUES (?, ?, ?, ?, "active")');
    $stmt->execute([$fullName, $username, $hash, $role]);

    json_response(true, 'User account created.', ['id' => (int)$pdo->lastInsertId()], 201);
}

if ($password !== '') {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('UPDATE users SET full_name = ?, username = ?, password_hash = ?, role = ? WHERE id = ?');
    $stmt->execute([$fullName, $username, $hash, $role, $id]);
} else {
    $stmt = $pdo->prepare('UPDATE users SET full_name = ?, username = ?, role = ? WHERE id = ?');
    $stmt->execute([$fullName, $username, $role, $id]);
}

json_response(true, 'User account updated.', ['id' => $id]);