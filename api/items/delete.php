<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');
require_auth('admin');

$data = get_request_data();
$id   = (int)($data['id'] ?? 0);

if ($id <= 0) {
    json_response(false, 'Valid item ID is required.', null, 400);
}

$pdo = get_pdo();

// Block deletion if currently in an active (Borrowed) rental
$activeStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM rental_items ri
     INNER JOIN rentals r ON r.id = ri.rental_id
     WHERE ri.item_id = ? AND r.status = "Borrowed"'
);
$activeStmt->execute([$id]);
if ((int)$activeStmt->fetchColumn() > 0) {
    json_response(false, 'Cannot delete item because it is currently rented out.', null, 409);
}

// Block deletion if referenced in historical rentals (preserves audit trail)
$histStmt = $pdo->prepare('SELECT COUNT(*) FROM rental_items WHERE item_id = ?');
$histStmt->execute([$id]);
if ((int)$histStmt->fetchColumn() > 0) {
    json_response(false, 'Item has existing rental history and cannot be deleted. Mark it inactive instead.', null, 409);
}

$del = $pdo->prepare('DELETE FROM items WHERE id = ?');
$del->execute([$id]);

if ($del->rowCount() === 0) {
    json_response(false, 'Item not found.', null, 404);
}

json_response(true, 'Item deleted successfully.');