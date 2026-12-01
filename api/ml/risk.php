<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');
require_auth(); // Accessible to authenticated Staff (Android) and Admin (Web)

// --- 1. Parse and validate JSON request body ---
$data       = get_request_data();
$patronId   = (int)($data['patron_id'] ?? 0);
$dueDateStr = trim((string)($data['due_date'] ?? ''));
$rawItems   = $data['items'] ?? null;

if ($patronId <= 0) {
    json_response(false, 'A valid patron_id (> 0) is required.', null, 400);
}

$today   = new DateTimeImmutable('today');
$dueDate = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDateStr);
if (!$dueDate || $dueDate->format('Y-m-d') !== $dueDateStr) {
    json_response(false, 'A valid due_date (YYYY-MM-DD) is required.', null, 400);
}
if ($dueDate < $today) {
    json_response(false, 'Due date cannot be in the past.', null, 400);
}

if (!is_array($rawItems) || count($rawItems) === 0) {
    json_response(false, 'A non-empty items array is required.', null, 400);
}

// Merge duplicate item_ids so quantities are aggregated accurately
$requestedQty = [];
foreach ($rawItems as $line) {
    if (!is_array($line)) {
        json_response(false, 'Each item entry must be an object with item_id and qty.', null, 400);
    }
    $itemId = (int)($line['item_id'] ?? 0);
    $qty    = (int)($line['qty'] ?? 0);
    if ($itemId <= 0) {
        json_response(false, 'Each item line must have a valid item_id (> 0).', null, 400);
    }
    if ($qty <= 0) {
        json_response(false, 'Each item line must have qty > 0.', null, 400);
    }
    $requestedQty[$itemId] = ($requestedQty[$itemId] ?? 0) + $qty;
}

// --- 2. Load trained Logistic Regression model artifact ---
$modelPath = __DIR__ . '/../../ml/model.json';
if (!is_file($modelPath) || !is_readable($modelPath)) {
    json_response(true, 'ML model not yet trained; risk scoring unavailable.', [
        'available' => false,
        'score'     => null,
        'band'      => 'N/A',
    ]);
}

$rawModel = file_get_contents($modelPath);
$model    = ($rawModel !== false) ? json_decode($rawModel, true) : null;

$isValidModel = is_array($model)
    && isset($model['feature_names'], $model['means'], $model['scales'], $model['coefficients'], $model['intercept'])
    && is_array($model['feature_names'])
    && is_array($model['means'])
    && is_array($model['scales'])
    && is_array($model['coefficients'])
    && is_numeric($model['intercept'])
    && count($model['feature_names']) > 0
    && count($model['feature_names']) === count($model['means'])
    && count($model['feature_names']) === count($model['scales'])
    && count($model['feature_names']) === count($model['coefficients']);

if (!$isValidModel) {
    json_response(true, 'ML model not yet trained; risk scoring unavailable.', [
        'available' => false,
        'score'     => null,
        'band'      => 'N/A',
    ]);
}

// --- 3. Compute live database features using parameterized PDO statements ---
$pdo = get_pdo();

// Verify patron exists
$patronStmt = $pdo->prepare('SELECT id FROM patrons WHERE id = ? LIMIT 1');
$patronStmt->execute([$patronId]);
if (!$patronStmt->fetch()) {
    json_response(false, 'Selected patron does not exist.', null, 404);
}

// (a) Patron historical late-return rate (default to 0.15 for new patrons with no past rentals)
$historyStmt = $pdo->prepare(
    'SELECT
         COUNT(*) AS total_rentals,
         COALESCE(SUM(
             CASE
                 WHEN (return_date IS NOT NULL AND DATE(return_date) > due_date)
                   OR (status = ? AND due_date < CURDATE())
                 THEN 1 ELSE 0
             END
         ), 0) AS late_rentals
     FROM rentals
     WHERE patron_id = ?'
);
$historyStmt->execute(['Borrowed', $patronId]);
$history = $historyStmt->fetch();

$totalPastRentals   = (int)($history['total_rentals'] ?? 0);
$latePastRentals    = (int)($history['late_rentals'] ?? 0);
$patronPastLateRate = $totalPastRentals > 0 ? ($latePastRentals / $totalPastRentals) : 0.15;

// (b) Rental duration and weekend due-date indicator
$rentalDays   = max(1, (int)$today->diff($dueDate)->format('%a'));
$isWeekendDue = ((int)$dueDate->format('N') >= 6) ? 1 : 0;

// (c) Aggregate cart metrics from active items
$itemStmt = $pdo->prepare(
    'SELECT id, daily_rate, category, status FROM items WHERE id = ? LIMIT 1'
);

$totalQty      = 0;
$subtotal      = 0.0;
$hasHeavyCurio = 0;

foreach ($requestedQty as $itemId => $qty) {
    $itemStmt->execute([$itemId]);
    $item = $itemStmt->fetch();
    if (!$item || $item['status'] !== 'active') {
        json_response(false, 'One of the selected items is unavailable.', null, 400);
    }

    $rate      = (float)$item['daily_rate'];
    $totalQty += $qty;
    $subtotal  = round($subtotal + round($qty * $rate * $rentalDays, 2), 2);

    if (strcasecmp(trim((string)$item['category']), 'Heavy Curios') === 0) {
        $hasHeavyCurio = 1;
    }
}

$featureValues = [
    'rental_days'           => (float)$rentalDays,
    'total_qty'             => (float)$totalQty,
    'subtotal'              => $subtotal,
    'patron_past_late_rate' => $patronPastLateRate,
    'is_weekend_due'        => (float)$isWeekendDue,
    'has_heavy_curio'       => (float)$hasHeavyCurio,
];

// --- 4. Standardized Logistic Regression inference ---
$featureNames = $model['feature_names'];
$means        = $model['means'];
$scales       = $model['scales'];
$coefficients = $model['coefficients'];
$intercept    = (float)$model['intercept'];

$z = $intercept;
foreach ($featureNames as $i => $featureName) {
    if (!array_key_exists($featureName, $featureValues)) {
        json_response(true, 'ML model not yet trained; risk scoring unavailable.', [
            'available' => false,
            'score'     => null,
            'band'      => 'N/A',
        ]);
    }
    $xVal  = (float)$featureValues[$featureName];
    $mean  = (float)$means[$i];
    $scale = (float)$scales[$i];
    $coef  = (float)$coefficients[$i];

    $z += $coef * (($xVal - $mean) / ($scale != 0.0 ? $scale : 1.0));
}

// Clamp exponent input to prevent floating-point overflow
$z     = max(-500.0, min(500.0, $z));
$prob  = 1.0 / (1.0 + exp(-$z));
$score = round($prob * 100.0, 1);

$thresholds = is_array($model['thresholds'] ?? null) ? $model['thresholds'] : [];
$lowMax     = (float)($thresholds['low_max'] ?? 34.99);
$medMax     = (float)($thresholds['medium_max'] ?? $thresholds['med_max'] ?? 64.99);

if ($score <= $lowMax) {
    $band = 'Low';
} elseif ($score <= $medMax) {
    $band = 'Medium';
} else {
    $band = 'High';
}

json_response(true, 'Late-return risk computed.', [
    'available' => true,
    'score'     => $score,
    'band'      => $band,
    'features'  => [
        'rental_days'           => $rentalDays,
        'total_qty'             => $totalQty,
        'subtotal'              => $subtotal,
        'patron_past_late_rate' => round($patronPastLateRate, 4),
        'is_weekend_due'        => $isWeekendDue,
        'has_heavy_curio'       => $hasHeavyCurio,
    ],
]);
