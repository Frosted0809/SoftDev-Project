<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');
$currentAdmin = require_auth('admin');

$data = get_request_data();
$id   = (int)($data['id'] ?? 0);

if ($id <= 0) {
    json_response(false, 'Valid user ID is required.', null, 400);
}
if ($id === (int)$currentAdmin['id']) {
    json_response(false, 'You cannot disable your own administrator account.', null, 400);
}

$pdo = get_pdo();
$stmt = $pdo->prepare('SELECT id, status FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$target = $stmt->fetch();

if (!$target) {
    json_response(false, 'User not found.', null, 404);
}

$newStatus = $target['status'] === 'active' ? 'disabled' : 'active';
$pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $id]);

// Immediately revoke active mobile tokens if account is disabled
if ($newStatus === 'disabled') {
    $pdo->prepare('DELETE FROM api_tokens WHERE user_id = ?')->execute([$id]);
}

json_response(true, 'User status updated to ' . $newStatus . '.', [
    'id'     => $id,
    'status' => $newStatus,
]);