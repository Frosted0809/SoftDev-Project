<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('GET');
require_auth('admin');

$type  = strtolower(trim((string)($_GET['type'] ?? 'monthly'))); // 'daily' or 'monthly'
$date  = trim((string)($_GET['date'] ?? date('Y-m-d')));
$month = trim((string)($_GET['month'] ?? date('Y-m')));

$pdo = get_pdo();

if ($type === 'daily') {
    $whereClause = 'DATE(r.rental_date) = ?';
    $param       = $date;
    $label       = $date;
} else {
    $whereClause = 'DATE_FORMAT(r.rental_date, "%Y-%m") = ?';
    $param       = $month;
    $label       = $month;
}

// 1. Summary totals
$sumStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total_rentals,
            COALESCE(SUM(r.subtotal), 0) AS rental_revenue,
            COALESCE(SUM(r.late_fee), 0) AS late_fees,
            COALESCE(SUM(r.total), 0) AS gross_sales
     FROM rentals r
     WHERE {$whereClause}"
);
$sumStmt->execute([$param]);
$summary = $sumStmt->fetch();

$totalRentals = (int)$summary['total_rentals'];
$grossSales   = (float)$summary['gross_sales'];
$summary['total_rentals']   = $totalRentals;
$summary['rental_revenue']  = (float)$summary['rental_revenue'];
$summary['late_fees']       = (float)$summary['late_fees'];
$summary['gross_sales']     = $grossSales;
$summary['avg_per_rental']  = $totalRentals > 0 ? round($grossSales / $totalRentals, 2) : 0.0;

// 2. Daily breakdown (for Chart.js bar chart)
$dailyStmt = $pdo->prepare(
    "SELECT DATE(r.rental_date) AS day,
            COUNT(*) AS rental_count,
            COALESCE(SUM(r.total), 0) AS sales
     FROM rentals r
     WHERE {$whereClause}
     GROUP BY DATE(r.rental_date)
     ORDER BY day ASC"
);
$dailyStmt->execute([$param]);
$dailySeries = $dailyStmt->fetchAll();

// 3. Sales by item (line_total breakdown)
$itemStmt = $pdo->prepare(
    "SELECT i.code, i.name, i.category,
            SUM(ri.qty) AS total_units_rented,
            SUM(ri.line_total) AS rental_amount
     FROM rental_items ri
     INNER JOIN rentals r ON r.id = ri.rental_id
     INNER JOIN items i ON i.id = ri.item_id
     WHERE {$whereClause}
     GROUP BY i.id, i.code, i.name, i.category
     ORDER BY rental_amount DESC"
);
$itemStmt->execute([$param]);
$byItem = $itemStmt->fetchAll();

json_response(true, 'Report generated.', [
    'type'         => $type,
    'period'       => $label,
    'summary'      => $summary,
    'daily_series' => $dailySeries,
    'by_item'      => $byItem,
]);