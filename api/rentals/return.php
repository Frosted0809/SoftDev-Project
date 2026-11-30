<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');
require_auth();

$data        = get_request_data();
$rentalId    = (int)($data['rental_id'] ?? 0);
$lateFeeCash = isset($data['late_fee_cash']) ? (float)$data['late_fee_cash'] : 0.0;
$remarks     = trim((string)($data['remarks'] ?? ''));

if ($rentalId <= 0) {
    json_response(false, 'Valid rental_id is required.', null, 400);
}

$pdo = get_pdo();
$pdo->beginTransaction();

try {
    $stmt = $pdo->prepare('SELECT * FROM rentals WHERE id = ? FOR UPDATE');
    $stmt->execute([$rentalId]);
    $rental = $stmt->fetch();

    if (!$rental) {
        $pdo->rollBack();
        json_response(false, 'Rental not found.', null, 404);
    }

    if ($rental['status'] === 'Returned') {
        $pdo->rollBack();
        json_response(false, 'This rental has already been returned.', null, 409);
    }

    $lineStmt = $pdo->prepare(
        'SELECT ri.item_id, ri.qty, i.name, i.late_fee_per_day
         FROM rental_items ri
         INNER JOIN items i ON i.id = ri.item_id
         WHERE ri.rental_id = ?'
    );
    $lineStmt->execute([$rentalId]);
    $lines = $lineStmt->fetchAll();

    // Compute overdue days and late fee
    $today       = new DateTimeImmutable('today');
    $dueDate     = new DateTimeImmutable($rental['due_date']);
    $overdueDays = ($today > $dueDate) ? (int)$dueDate->diff($today)->format('%a') : 0;

    $lateFee = 0.0;
    foreach ($lines as $line) {
        $lateFee += (int)$line['qty'] * (float)$line['late_fee_per_day'] * $overdueDays;
    }
    $lateFee = round($lateFee, 2);

    if ($lateFee > 0 && $lateFeeCash < $lateFee) {
        $pdo->rollBack();
        json_response(false, 'Cash tendered is less than the late fee.', [
            'overdue_days' => $overdueDays,
            'late_fee'     => $lateFee,
        ], 400);
    }

    $lateFeeChange = $lateFee > 0 ? round($lateFeeCash - $lateFee, 2) : 0.0;
    $newTotal      = round((float)$rental['subtotal'] + $lateFee, 2);
    $finalRemarks  = $remarks !== '' ? $remarks : $rental['remarks'];

    // Restore stock for each item (locking each item row)
    $restoreStmt = $pdo->prepare(
        'UPDATE items SET available_qty = LEAST(total_qty, available_qty + ?) WHERE id = ?'
    );
    foreach ($lines as $line) {
        $restoreStmt->execute([$line['qty'], $line['item_id']]);
    }

    // Mark rental returned
    $upd = $pdo->prepare(
        'UPDATE rentals
         SET return_date = NOW(), late_fee = ?, total = ?, status = "Returned", remarks = ?
         WHERE id = ?'
    );
    $upd->execute([$lateFee, $newTotal, $finalRemarks, $rentalId]);

    $pdo->commit();

    json_response(true, 'Return processed successfully.', [
        'rental_id'       => $rentalId,
        'rental_no'       => $rental['rental_no'],
        'return_date'     => date('Y-m-d H:i:s'),
        'overdue_days'    => $overdueDays,
        'subtotal'        => (float)$rental['subtotal'],
        'late_fee'        => $lateFee,
        'total'           => $newTotal,
        'late_fee_cash'   => $lateFeeCash,
        'late_fee_change' => $lateFeeChange,
        'status'          => 'Returned',
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}