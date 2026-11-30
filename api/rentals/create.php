<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_auth(); // Staff (mobile) or Admin can create

$data         = get_request_data();
$patronId     = (int)($data['patron_id'] ?? 0);
$dueDateStr   = trim((string)($data['due_date'] ?? ''));
$eventVenue   = trim((string)($data['event_venue'] ?? ''));
$cashTendered = isset($data['cash_tendered']) ? (float)$data['cash_tendered'] : -1.0;
$remarks      = trim((string)($data['remarks'] ?? ''));
$lateRisk     = isset($data['late_risk']) && $data['late_risk'] !== '' ? (float)$data['late_risk'] : null;
$rawItems     = $data['items'] ?? [];

if ($patronId <= 0) {
    json_response(false, 'Patron is required.', null, 400);
}
if ($eventVenue === '') {
    json_response(false, 'Event venue is required.', null, 400);
}
if (!is_array($rawItems) || count($rawItems) === 0) {
    json_response(false, 'At least one item is required.', null, 400);
}

// Validate due date format (YYYY-MM-DD) and ensure it is not in the past
$today   = new DateTimeImmutable('today');
$dueDate = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDateStr);
if (!$dueDate || $dueDate->format('Y-m-d') !== $dueDateStr) {
    json_response(false, 'Valid due date (YYYY-MM-DD) is required.', null, 400);
}
if ($dueDate < $today) {
    json_response(false, 'Due date cannot be earlier than today.', null, 400);
}

$diffDays   = (int)$today->diff($dueDate)->format('%a');
$rentalDays = max(1, $diffDays);

// Merge duplicate item_ids so stock checks cannot be bypassed
$requestedQty = [];
foreach ($rawItems as $line) {
    $itemId = (int)($line['item_id'] ?? 0);
    $qty    = (int)($line['qty'] ?? 0);
    if ($itemId <= 0) {
        json_response(false, 'Each item line must have a valid item_id.', null, 400);
    }
    if ($qty <= 0) {
        json_response(false, 'Quantity must be greater than 0.', null, 400);
    }
    $requestedQty[$itemId] = ($requestedQty[$itemId] ?? 0) + $qty;
}

$pdo = get_pdo();

// Verify patron exists
$pStmt = $pdo->prepare('SELECT id, full_name FROM patrons WHERE id = ? LIMIT 1');
$pStmt->execute([$patronId]);
$patron = $pStmt->fetch();
if (!$patron) {
    json_response(false, 'Selected patron does not exist.', null, 404);
}

$pdo->beginTransaction();
try {
    $subtotal   = 0.0;
    $lineRows   = [];
    $lockStmt   = $pdo->prepare('SELECT id, code, name, daily_rate, available_qty, status FROM items WHERE id = ? FOR UPDATE');
    $deductStmt = $pdo->prepare('UPDATE items SET available_qty = available_qty - ? WHERE id = ?');

    foreach ($requestedQty as $itemId => $qty) {
        $lockStmt->execute([$itemId]);
        $item = $lockStmt->fetch();

        if (!$item || $item['status'] !== 'active') {
            $pdo->rollBack();
            json_response(false, 'One of the selected items is unavailable.', null, 400);
        }

        $avail = (int)$item['available_qty'];
        if ($qty > $avail) {
            $pdo->rollBack();
            json_response(false, "Only {$avail} available for {$item['name']}.", null, 400);
        }

        $rate      = (float)$item['daily_rate'];
        $lineTotal = round($qty * $rate * $rentalDays, 2);
        $subtotal  = round($subtotal + $lineTotal, 2);

        $lineRows[] = [
            'item_id'    => $itemId,
            'code'       => $item['code'],
            'name'       => $item['name'],
            'qty'        => $qty,
            'daily_rate' => $rate,
            'line_total' => $lineTotal,
        ];
    }

    if ($cashTendered < $subtotal) {
        $pdo->rollBack();
        json_response(false, 'Cash tendered is less than the total.', null, 400);
    }

    $changeAmount = round($cashTendered - $subtotal, 2);

    // Generate next sequential rental number (RN-YYYY-0001)
    $year   = date('Y');
    $prefix = "RN-{$year}-";
    $seqStmt = $pdo->prepare('SELECT rental_no FROM rentals WHERE rental_no LIKE ? ORDER BY id DESC LIMIT 1 FOR UPDATE');
    $seqStmt->execute([$prefix . '%']);
    $lastNo = $seqStmt->fetchColumn();
    $nextSeq = $lastNo ? ((int)substr((string)$lastNo, -4) + 1) : 1;
    $rentalNo = $prefix . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);

    // Insert rental header
    $insRental = $pdo->prepare(
        'INSERT INTO rentals
         (rental_no, patron_id, staff_id, rental_date, due_date, event_venue, rental_days,
          subtotal, late_fee, total, cash_tendered, change_amount, payment_status, status, remarks, late_risk)
         VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, 0.00, ?, ?, ?, "paid", "Borrowed", ?, ?)'
    );
    $insRental->execute([
        $rentalNo,
        $patronId,
        $user['id'],
        $dueDateStr,
        $eventVenue,
        $rentalDays,
        $subtotal,
        $subtotal,
        $cashTendered,
        $changeAmount,
        $remarks !== '' ? $remarks : null,
        $lateRisk,
    ]);
    $rentalId = (int)$pdo->lastInsertId();

    // Insert rental lines and deduct stock
    $insLine = $pdo->prepare(
        'INSERT INTO rental_items (rental_id, item_id, qty, daily_rate, line_total) VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($lineRows as $line) {
        $insLine->execute([$rentalId, $line['item_id'], $line['qty'], $line['daily_rate'], $line['line_total']]);
        $deductStmt->execute([$line['qty'], $line['item_id']]);
    }

    $pdo->commit();

    json_response(true, 'Rental created successfully.', [
        'id'            => $rentalId,
        'rental_no'     => $rentalNo,
        'patron_name'   => $patron['full_name'],
        'staff_name'    => $user['full_name'],
        'rental_date'   => date('Y-m-d H:i:s'),
        'due_date'      => $dueDateStr,
        'event_venue'   => $eventVenue,
        'rental_days'   => $rentalDays,
        'subtotal'      => $subtotal,
        'late_fee'      => 0.00,
        'total'         => $subtotal,
        'cash_tendered' => $cashTendered,
        'change_amount' => $changeAmount,
        'status'        => 'Borrowed',
        'late_risk'     => $lateRisk,
        'items'         => $lineRows,
    ], 201);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}