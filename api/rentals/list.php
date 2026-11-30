<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('GET');
require_auth();

$search  = trim((string)($_GET['search'] ?? ''));
$from    = trim((string)($_GET['from'] ?? ''));
$to      = trim((string)($_GET['to'] ?? ''));
$status  = trim((string)($_GET['status'] ?? '')); // Borrowed, Returned, Overdue
$payment = trim((string)($_GET['payment_status'] ?? ''));
$todayOnly = isset($_GET['today']) && $_GET['today'] === '1';

$sql = 'SELECT r.id, r.rental_no, r.patron_id, p.patron_no, p.full_name AS patron_name,
               r.staff_id, u.full_name AS staff_name, r.rental_date, r.due_date, r.return_date,
               r.event_venue, r.rental_days, r.subtotal, r.late_fee, r.total,
               r.cash_tendered, r.change_amount, r.payment_status, r.status, r.remarks, r.late_risk,
               CASE WHEN r.status = "Borrowed" AND r.due_date < CURDATE() THEN 1 ELSE 0 END AS is_overdue,
               (SELECT GROUP_CONCAT(CONCAT(i.name, " x", ri.qty) SEPARATOR ", ")
                FROM rental_items ri INNER JOIN items i ON i.id = ri.item_id
                WHERE ri.rental_id = r.id) AS items_summary
        FROM rentals r
        INNER JOIN patrons p ON p.id = r.patron_id
        INNER JOIN users u ON u.id = r.staff_id
        WHERE 1=1';
$params = [];

if ($search !== '') {
    $sql .= ' AND (r.rental_no LIKE ? OR p.full_name LIKE ? OR r.event_venue LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($todayOnly) {
    $sql .= ' AND DATE(r.rental_date) = CURDATE()';
} else {
    if ($from !== '') {
        $sql .= ' AND DATE(r.rental_date) >= ?';
        $params[] = $from;
    }
    if ($to !== '') {
        $sql .= ' AND DATE(r.rental_date) <= ?';
        $params[] = $to;
    }
}

if ($status === 'Overdue') {
    $sql .= ' AND r.status = "Borrowed" AND r.due_date < CURDATE()';
} elseif (in_array($status, ['Borrowed', 'Returned'], true)) {
    $sql .= ' AND r.status = ?';
    $params[] = $status;
}

if (in_array($payment, ['paid', 'unpaid'], true)) {
    $sql .= ' AND r.payment_status = ?';
    $params[] = $payment;
}

$sql .= ' ORDER BY r.rental_date DESC, r.id DESC';

$stmt = get_pdo()->prepare($sql);
$stmt->execute($params);

json_response(true, 'Rentals fetched.', $stmt->fetchAll());