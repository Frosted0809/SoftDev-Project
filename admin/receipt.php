<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/common.php';
$admin = require_admin_page();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT r.*, p.patron_no, p.full_name AS patron_name, p.affiliation, p.contact_no, u.full_name AS staff_name
     FROM rentals r
     INNER JOIN patrons p ON p.id = r.patron_id
     INNER JOIN users u ON u.id = r.staff_id
     WHERE r.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$r = $stmt->fetch();

if (!$r) {
    set_flash('danger', 'Transaction not found.');
    header('Location: transactions.php');
    exit;
}

$lines = $pdo->prepare(
    'SELECT i.code, i.name, ri.qty, ri.daily_rate, ri.line_total
     FROM rental_items ri INNER JOIN items i ON i.id = ri.item_id
     WHERE ri.rental_id = ?'
);
$lines->execute([$id]);
$items = $lines->fetchAll();

render_header('Rental Receipt — ' . $r['rental_no'], 'transactions', $admin);
?>
<div class="mb-3 no-print d-flex gap-2">
  <a href="transactions.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Transactions</a>
  <button onclick="window.print()" class="btn btn-sm btn-ga">Print / Save PDF</button>
</div>

<div class="ga-card p-4 mx-auto" style="max-width: 720px;">
  <div class="text-center border-bottom pb-3 mb-3">
    <h2 class="h4 ga-serif mb-0" style="color: var(--ga-emerald);">GRIMWALD ATELIER</h2>
    <div class="small text-muted">European Theatrical Costume &amp; Curio Rental House</div>
    <div class="small fw-semibold mt-1">Official Transaction Summary &amp; Receipt</div>
  </div>

  <div class="row small mb-3">
    <div class="col-6">
      <div><strong>Rental No.:</strong> <?= e($r['rental_no']) ?></div>
      <div><strong>Date Issued:</strong> <?= e(date('M d, Y g:i A', strtotime($r['rental_date']))) ?></div>
      <div><strong>Due Date:</strong> <?= e($r['due_date']) ?> (<?= (int)$r['rental_days'] ?> day/s)</div>
      <?php if ($r['return_date']): ?>
        <div><strong>Returned On:</strong> <?= e(date('M d, Y g:i A', strtotime($r['return_date']))) ?></div>
      <?php endif; ?>
    </div>
    <div class="col-6 text-end">
      <div><strong>Patron:</strong> <?= e($r['patron_name']) ?> (<?= e($r['patron_no']) ?>)</div>
      <div><strong>Affiliation:</strong> <?= e($r['affiliation']) ?></div>
      <div><strong>Event Venue:</strong> <?= e($r['event_venue']) ?></div>
      <div><strong>Processed By:</strong> <?= e($r['staff_name']) ?></div>
    </div>
  </div>

  <table class="table table-sm table-bordered small mb-3">
    <thead class="table-light">
      <tr><th>Code</th><th>Item</th><th class="text-center">Qty</th><th class="text-end">Daily Rate</th><th class="text-end">Line Total</th></tr>
    </thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['code']) ?></td>
          <td><?= e($it['name']) ?></td>
          <td class="text-center"><?= (int)$it['qty'] ?></td>
          <td class="text-end"><?= peso($it['daily_rate']) ?></td>
          <td class="text-end"><?= peso($it['line_total']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="row justify-content-end small">
    <div class="col-md-6">
      <div class="d-flex justify-content-between"><span>Subtotal:</span><span><?= peso($r['subtotal']) ?></span></div>
      <div class="d-flex justify-content-between"><span>Late Fee:</span><span><?= peso($r['late_fee']) ?></span></div>
      <div class="d-flex justify-content-between fw-bold fs-6 border-top pt-2 mt-1"><span>TOTAL:</span><span><?= peso($r['total']) ?></span></div>
      <div class="d-flex justify-content-between mt-1"><span>Cash Tendered:</span><span><?= peso($r['cash_tendered']) ?></span></div>
      <div class="d-flex justify-content-between"><span>Change:</span><span><?= peso($r['change_amount']) ?></span></div>
    </div>
  </div>

  <?php if (!empty($r['remarks'])): ?>
    <div class="mt-3 pt-2 border-top small text-muted"><strong>Remarks:</strong> <?= e($r['remarks']) ?></div>
  <?php endif; ?>
</div>
<?php render_footer(); ?>