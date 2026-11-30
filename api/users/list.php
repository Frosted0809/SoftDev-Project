<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('GET');
require_auth('admin');

$search = trim((string)($_GET['search'] ?? ''));

$sql = 'SELECT id, full_name, username, role, status, last_login, created_at FROM users WHERE 1=1';
$params = [];

if ($search !== '') {
    $sql .= ' AND (full_name LIKE ? OR username LIKE ?)';
    $like = '%' . $search . '%';
    $params = [$like, $like];
}

$sql .= ' ORDER BY role ASC, full_name ASC';

$stmt = get_pdo()->prepare($sql);
$stmt->execute($params);

json_response(true, 'Users fetched.', $stmt->fetchAll());