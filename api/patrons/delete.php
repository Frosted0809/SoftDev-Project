<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');
require_auth('admin');

$data = get_request_data();
$id   = (int)($data['id'] ?? 0);

if ($id <= 0) {
    json_response(false, 'Valid patron ID is required.', null, 400);
}

$pdo = get_pdo();

$active = $pdo->prepare('SELECT COUNT(*) FROM rentals WHERE patron_id = ? AND status = "Borrowed"');
$active->execute([$id]);
if ((int)$active->fetchColumn() > 0) {
    json_response(false, 'Cannot delete patron with active borrowed rentals.', null, 409);
}

$hist = $pdo->prepare('SELECT COUNT(*) FROM rentals WHERE patron_id = ?');
$hist->execute([$id]);
if ((int)$hist->fetchColumn() > 0) {
    json_response(false, 'Cannot delete patron with existing rental history.', null, 409);
}

$del = $pdo->prepare('DELETE FROM patrons WHERE id = ?');
$del->execute([$id]);

if ($del->rowCount() === 0) {
    json_response(false, 'Patron not found.', null, 404);
}

json_response(true, 'Patron deleted successfully.');