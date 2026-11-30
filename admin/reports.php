<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/common.php';
$admin = require_admin_page();
$pdo = db();

$type  = ($_GET['type'] ?? 'monthly') === 'daily' ? 'daily' : 'monthly';
$date  = trim((string)($_GET['date'] ?? date('Y-m-d')));
$month = trim((string)($_GET['month'] ?? date('Y-m')));

$where = $type === 'daily' ? 'DATE(r.rental_date) = ?' : 'DATE_FORMAT(r.rental_date, "%Y-%m") = ?';
$param = $type === 'daily' ? $date : $month;

$sum = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(subtotal),0) AS sub, COALESCE(SUM(late_fee),0) AS late, COALESCE(SUM(total),0) AS gross FROM rentals r WHERE {$where}");
$sum->execute([$param]);
$summary = $sum->fetch();
$avg = (int)$summary['cnt'] > 0 ? ((float)$summary['gross'] / (int)$summary['cnt']) : 0.0;

$daily = $pdo->prepare("SELECT DATE(r.rental_date) AS day, COALESCE(SUM(r.total),0) AS sales FROM rentals r WHERE {$where} GROUP BY DATE(r.rental_date) ORDER BY day ASC");
$daily->execute([$param]);
$dailyRows = $daily->fetchAll();

$byItem = $pdo->prepare(
    "SELECT i.code, i.name, SUM(ri.qty) AS units, SUM(ri.line_total) AS amount
     FROM rental_items ri INNER JOIN rentals r ON r.id = ri.rental_id INNER JOIN items i ON i.id = ri.item_id
     WHERE {$where} GROUP BY i.id, i.code, i.name ORDER BY amount DESC"
);
$byItem->execute([$param]);
$itemRows = $byItem->fetchAll();

render_header('Sales Reports', 'reports', $admin);
?>
<div class="ga-card p-3 mb-4 no-print">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label small mb-1">Report Type</label>
      <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="monthly" <?= $type === 'monthly' ? 'selected' : '' ?>>Monthly</option>
        <option value="daily"   <?= $type === 'daily'   ? 'selected' : '' ?>>Daily</option>
      </select>
    </div>
    <?php if ($type === 'daily'): ?>
      <div class="col-md-3">
        <label class="form-label small mb-1">Date</label>
        <input type="date" name="date" class="form-control form-control-sm" value="<?= e($date) ?>">
      </div>
    <?php else: ?>
      <div class="col-md-3">
        <label class="form-label small mb-1">Month</label>
        <input type="month" name="month" class="form-control form-control-sm" value="<?= e($month) ?>">
      </div>
    <?php endif; ?>
    <div class="col-md-6 d-flex gap-2">
      <button class="btn btn-sm btn-ga">Generate</button>
      <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-dark">Print / Download PDF</button>
    </div>
  </form>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-3"><div class="ga-card p-3"><div class="ga-kpi-label">Total Rentals</div><div class="ga-kpi-value"><?= (int)$summary['cnt'] ?></div></div></div>
  <div class="col-md-3"><div class="ga-card p-3"><div class="ga-kpi-label">Gross Sales</div><div class="ga-kpi-value"><?= peso($summary['gross']) ?></div></div></div>
  <div class="col-md-3"><div class="ga-card p-3"><div class="ga-kpi-label">Late Fees Collected</div><div class="ga-kpi-value"><?= peso($summary['late']) ?></div></div></div>
  <div class="col-md-3"><div class="ga-card p-3"><div class="ga-kpi-label">Average Per Rental</div><div class="ga-kpi-value"><?= peso($avg) ?></div></div></div>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <div class="ga-card p-3 h-100">
      <h2 class="h6 ga-serif mb-3">Sales Trend (<?= e($param) ?>)</h2>
      <canvas id="salesChart" height="200"></canvas>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="ga-card p-3 h-100">
      <h2 class="h6 ga-serif mb-3">Rental Revenue by Item</h2>
      <div class="table-responsive">
        <table class="table table-sm small mb-0">
          <thead class="table-light"><tr><th>Item</th><th class="text-center">Units</th><th class="text-end">Amount</th></tr></thead>
          <tbody>
            <?php $sumItems = 0.0; foreach ($itemRows as $ir): $sumItems += (float)$ir['amount']; ?>
              <tr>
                <td><?= e($ir['code'] . ' — ' . $ir['name']) ?></td>
                <td class="text-center"><?= (int)$ir['units'] ?></td>
                <td class="text-end"><?= peso($ir['amount']) ?></td>
              </tr>
            <?php endforeach; ?>
            <tr class="fw-bold table-light">
              <td colspan="2">Total Rental Subtotal</td>
              <td class="text-end"><?= peso($sumItems) ?></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const labels = <?= json_encode(array_column($dailyRows, 'day')) ?>;
const values = <?= json_encode(array_map('floatval', array_column($dailyRows, 'sales'))) ?>;
new Chart(document.getElementById('salesChart'), {
  type: 'bar',
  data: {
    labels: labels,
    datasets: [{ label: 'Daily Sales (₱)', data: values, backgroundColor: '#1B4332', borderRadius: 4 }]
  },
  options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});
</script>
<?php render_footer(); ?>