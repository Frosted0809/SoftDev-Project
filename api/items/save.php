<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');
require_auth('admin');

$data = get_request_data();

$id            = (int)($data['id'] ?? 0);
$code          = strtoupper(trim((string)($data['code'] ?? '')));
$name          = trim((string)($data['name'] ?? ''));
$category      = trim((string)($data['category'] ?? ''));
$serialNo      = trim((string)($data['serial_no'] ?? ''));
$dailyRate     = isset($data['daily_rate']) ? (float)$data['daily_rate'] : -1.0;
$lateFee       = isset($data['late_fee_per_day']) ? (float)$data['late_fee_per_day'] : 0.0;
$totalQty      = isset($data['total_qty']) ? (int)$data['total_qty'] : -1;
$itemCondition = (string)($data['item_condition'] ?? 'Good');
$status        = (string)($data['status'] ?? 'active');

$validConditions = ['Mint', 'Good', 'Aged', 'Needs repair'];
$validStatuses   = ['active', 'inactive'];

if ($code === '' || $name === '' || $category === '') {
    json_response(false, 'Code, name, and category are required.', null, 400);
}
if ($dailyRate <= 0) {
    json_response(false, 'Rate must be greater than 0.', null, 400);
}
if ($lateFee < 0) {
    json_response(false, 'Late fee per day cannot be negative.', null, 400);
}
if ($totalQty < 0) {
    json_response(false, 'Total quantity cannot be negative.', null, 400);
}
if (!in_array($itemCondition, $validConditions, true)) {
    json_response(false, 'Invalid item condition.', null, 400);
}
if (!in_array($status, $validStatuses, true)) {
    json_response(false, 'Invalid status.', null, 400);
}

$pdo = get_pdo();

// Check duplicate code
$dupStmt = $pdo->prepare('SELECT id FROM items WHERE code = ? AND id <> ? LIMIT 1');
$dupStmt->execute([$code, $id]);
if ($dupStmt->fetch()) {
    json_response(false, 'Item code already exists.', null, 409);
}

if ($id === 0) {
    $stmt = $pdo->prepare(
        'INSERT INTO items (code, name, category, serial_no, daily_rate, late_fee_per_day, total_qty, available_qty, item_condition, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$code, $name, $category, $serialNo !== '' ? $serialNo : null, $dailyRate, $lateFee, $totalQty, $totalQty, $itemCondition, $status]);

    json_response(true, 'Item added successfully.', ['id' => (int)$pdo->lastInsertId()], 201);
}

// Edit existing item: block setting total_qty below units currently rented out
$pdo->beginTransaction();
try {
    $curStmt = $pdo->prepare('SELECT total_qty, available_qty FROM items WHERE id = ? FOR UPDATE');
    $curStmt->execute([$id]);
    $current = $curStmt->fetch();

    if (!$current) {
        $pdo->rollBack();
        json_response(false, 'Item not found.', null, 404);
    }

    $unitsOut = (int)$current['total_qty'] - (int)$current['available_qty'];
    if ($totalQty < $unitsOut) {
        $pdo->rollBack();
        json_response(false, "Total quantity cannot be less than the {$unitsOut} unit(s) currently rented out.", null, 400);
    }

    $newAvailable = $totalQty - $unitsOut;

    $upd = $pdo->prepare(
        'UPDATE items
         SET code = ?, name = ?, category = ?, serial_no = ?, daily_rate = ?, late_fee_per_day = ?,
             total_qty = ?, available_qty = ?, item_condition = ?, status = ?
         WHERE id = ?'
    );
    $upd->execute([$code, $name, $category, $serialNo !== '' ? $serialNo : null, $dailyRate, $lateFee, $totalQty, $newAvailable, $itemCondition, $status, $id]);

    $pdo->commit();
    json_response(true, 'Item updated successfully.', ['id' => $id, 'available_qty' => $newAvailable]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}