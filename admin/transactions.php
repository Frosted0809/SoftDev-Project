<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/common.php';
$admin = require_admin_page();
$pdo = db();

$search  = trim((string)($_GET['search'] ?? ''));
$from    = trim((string)($_GET['from'] ?? ''));
$to      = trim((string)($_GET['to'] ?? ''));
$status  = trim((string)($_GET['status'] ?? ''));
$payment = trim((string)($_GET['payment'] ?? ''));

$sql = 'SELECT r.*, p.full_name AS patron_name, u.full_name AS staff_name,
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
    $params[] = $like; $params[] = $like; $params[] = $like;
}
if ($from !== '') {
    $sql .= ' AND DATE(r.rental_date) >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $sql .= ' AND DATE(r.rental_date) <= ?';
    $params[] = $to;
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
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

render_header('Transactions', 'transactions', $admin);
?>
<div class="ga-card p-3">
  <form method="get" class="row g-2 align-items-end mb-3">
    <div class="col-md-3">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="search" class="form-control form-control-sm" placeholder="Rental # or patron..." value="<?= e($search) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">From</label>
      <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">To</label>
      <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All</option>
        <option value="Borrowed" <?= $status === 'Borrowed' ? 'selected' : '' ?>>Borrowed</option>
        <option value="Overdue"  <?= $status === 'Overdue'  ? 'selected' : '' ?>>Overdue</option>
        <option value="Returned" <?= $status === 'Returned' ? 'selected' : '' ?>>Returned</option>
      </select>
    </div>
    <div class="col-md-3 d-flex gap-2">
      <button class="btn btn-sm btn-ga">Filter</button>
      <a href="transactions.php" class="btn btn-sm btn-outline-secondary">Reset</a>
    </div>
  </form>

  <div class="table-responsive">
    <table class="table table-hover align-middle small mb-0">
      <thead class="table-light">
        <tr>
          <th>Rental #</th><th>Date</th><th>Patron</th><th>Items</th>
          <th>Due Date</th><th>Total</th><th>Status</th><th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No matching transactions found.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="fw-semibold"><?= e($r['rental_no']) ?></td>
            <td><?= e(date('M d, Y g:i A', strtotime($r['rental_date']))) ?></td>
            <td><?= e($r['patron_name']) ?></td>
            <td><?= e($r['items_summary']) ?></td>
            <td><?= e($r['due_date']) ?></td>
            <td class="fw-semibold"><?= peso($r['total']) ?></td>
            <td>
              <?php if ((int)$r['is_overdue'] === 1): ?>
                <span class="badge bg-danger">Overdue</span>
              <?php elseif ($r['status'] === 'Returned'): ?>
                <span class="badge bg-secondary">Returned</span>
              <?php else: ?>
                <span class="badge bg-primary">Borrowed</span>
              <?php endif; ?>
            </td>
            <td><a class="btn btn-sm btn-outline-dark" href="receipt.php?id=<?= (int)$r['id'] ?>">Receipt</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="small text-muted mt-2">Showing <?= count($rows) ?> transaction(s).</div>
</div>
<?php render_footer(); ?>