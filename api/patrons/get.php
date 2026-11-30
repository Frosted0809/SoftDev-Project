<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('GET');
require_auth();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    json_response(false, 'Valid patron ID is required.', null, 400);
}

$stmt = get_pdo()->prepare('SELECT * FROM patrons WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$patron = $stmt->fetch();

if (!$patron) {
    json_response(false, 'Patron not found.', null, 404);
}

json_response(true, 'Patron fetched.', $patron);