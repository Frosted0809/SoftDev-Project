<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('GET');
require_auth();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    json_response(false, 'Valid rental ID is required.', null, 400);
}

$pdo = get_pdo();
$stmt = $pdo->prepare(
    'SELECT r.*, p.patron_no, p.full_name AS patron_name, p.affiliation, p.contact_no,
            u.full_name AS staff_name,
            CASE WHEN r.status = "Borrowed" AND r.due_date < CURDATE() THEN 1 ELSE 0 END AS is_overdue
     FROM rentals r
     INNER JOIN patrons p ON p.id = r.patron_id
     INNER JOIN users u ON u.id = r.staff_id
     WHERE r.id = ?
     LIMIT 1'
);
$stmt->execute([$id]);
$rental = $stmt->fetch();

if (!$rental) {
    json_response(false, 'Rental not found.', null, 404);
}

$lineStmt = $pdo->prepare(
    'SELECT ri.id, ri.item_id, i.code, i.name, i.category, ri.qty, ri.daily_rate, i.late_fee_per_day, ri.line_total
     FROM rental_items ri
     INNER JOIN items i ON i.id = ri.item_id
     WHERE ri.rental_id = ?'
);
$lineStmt->execute([$id]);
$items = $lineStmt->fetchAll();

// Compute live late-fee preview if still Borrowed
$overdueDays      = 0;
$estimatedLateFee = (float)$rental['late_fee'];

if ($rental['status'] === 'Borrowed') {
    $today   = new DateTimeImmutable('today');
    $dueDate = new DateTimeImmutable($rental['due_date']);
    if ($today > $dueDate) {
        $overdueDays = (int)$dueDate->diff($today)->format('%a');
        $estimatedLateFee = 0.0;
        foreach ($items as $line) {
            $estimatedLateFee += (int)$line['qty'] * (float)$line['late_fee_per_day'] * $overdueDays;
        }
        $estimatedLateFee = round($estimatedLateFee, 2);
    }
}

$rental['overdue_days']       = $overdueDays;
$rental['estimated_late_fee'] = $estimatedLateFee;
$rental['items']              = $items;

json_response(true, 'Rental details fetched.', $rental);