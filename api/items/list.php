<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('GET');
require_auth(); // Both admin and staff can view items

$search        = trim((string)($_GET['search'] ?? ''));
$category      = trim((string)($_GET['category'] ?? ''));
$onlyAvailable = isset($_GET['only_available']) && $_GET['only_available'] === '1';

$sql = 'SELECT id, code, name, category, serial_no, daily_rate, late_fee_per_day,
               total_qty, available_qty, item_condition, status, created_at
        FROM items
        WHERE 1=1';
$params = [];

if ($search !== '') {
    $sql .= ' AND (code LIKE ? OR name LIKE ? OR category LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($category !== '') {
    $sql .= ' AND category = ?';
    $params[] = $category;
}

if ($onlyAvailable) {
    $sql .= ' AND status = "active" AND available_qty > 0';
}

$sql .= ' ORDER BY code ASC';

$stmt = get_pdo()->prepare($sql);
$stmt->execute($params);

json_response(true, 'Items fetched.', $stmt->fetchAll());