<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('GET');
require_auth();

$search = trim((string)($_GET['search'] ?? ''));

$sql = 'SELECT id, patron_no, full_name, affiliation, contact_no, created_at FROM patrons WHERE 1=1';
$params = [];

if ($search !== '') {
    $sql .= ' AND (patron_no LIKE ? OR full_name LIKE ? OR affiliation LIKE ?)';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like];
}

$sql .= ' ORDER BY full_name ASC';

$stmt = get_pdo()->prepare($sql);
$stmt->execute($params);

json_response(true, 'Patrons fetched.', $stmt->fetchAll());