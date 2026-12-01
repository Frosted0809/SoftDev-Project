<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/common.php';
$admin = require_admin_page();
$pdo = db();

// --- KPI Queries (parameterized prepared statements) ---

// 1. Active Borrowed Rentals
$stmt = $pdo->prepare('SELECT COUNT(*) FROM rentals WHERE status = ?');
$stmt->execute(['Borrowed']);
$activeBorrowedCount = (int)$stmt->fetchColumn();

// 2. Overdue Rentals
$stmt = $pdo->prepare('SELECT COUNT(*) FROM rentals WHERE status = ? AND due_date < CURDATE()');
$stmt->execute(['Borrowed']);
$overdueCount = (int)$stmt->fetchColumn();

// 3. Today's Revenue
$stmt = $pdo->prepare('SELECT COALESCE(SUM(total), 0) FROM rentals WHERE DATE(rental_date) = CURDATE()');
$stmt->execute();
$todayRevenue = (float)$stmt->fetchColumn();

// 4. Low Stock Items (active items with available_qty <= 2)
$lowStockThreshold = 2;
$stmt = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status = ? AND available_qty <= ?');
$stmt->execute(['active', $lowStockThreshold]);
$lowStockCount = (int)$stmt->fetchColumn();

// --- Two-Column Widgets ---

// At-Risk Active Rentals (Borrowed, highest late_risk first, earliest due_date first, limit 6)
$stmt = $pdo->prepare(
    'SELECT r.id, r.rental_no, r.due_date, r.late_risk, p.full_name AS patron_name,
            CASE WHEN r.due_date < CURDATE() THEN 1 ELSE 0 END AS is_overdue
     FROM rentals r
     INNER JOIN patrons p ON p.id = r.patron_id
     WHERE r.status = ?
     ORDER BY r.late_risk DESC, r.due_date ASC
     LIMIT 6'
);
$stmt->execute(['Borrowed']);
$atRiskRentals = $stmt->fetchAll();

// Low Stock Alerts (active items with available_qty <= 2, lowest stock first, limit 6)
$stmt = $pdo->prepare(
    'SELECT id, code, name, category, available_qty, total_qty
     FROM items
     WHERE status = ? AND available_qty <= ?
     ORDER BY available_qty ASC, name ASC
     LIMIT 6'
);
$stmt->execute(['active', $lowStockThreshold]);
$lowStockItems = $stmt->fetchAll();

// --- Recent Rentals (latest 8 joining patrons and users) ---
$stmt = $pdo->prepare(
    'SELECT r.id, r.rental_no, r.rental_date, r.event_venue, r.due_date, r.total, r.status,
            p.full_name AS patron_name, u.full_name AS staff_name,
            CASE WHEN r.status = ? AND r.due_date < CURDATE() THEN 1 ELSE 0 END AS is_overdue
     FROM rentals r
     INNER JOIN patrons p ON p.id = r.patron_id
     INNER JOIN users u ON u.id = r.staff_id
     ORDER BY r.rental_date DESC, r.id DESC
     LIMIT 8'
);
$stmt->execute(['Borrowed']);
$recentRentals = $stmt->fetchAll();

/**
 * Return Bootstrap badge class and label for a rental's late_risk score.
 *
 * @return array{0: string, 1: string} [badgeClass, labelText]
 */
function risk_badge(mixed $lateRisk): array
{
    if ($lateRisk === null || $lateRisk === '') {
        return ['bg-secondary', 'N/A'];
    }
    $score = (float)$lateRisk;
    $formatted = number_format($score, 1) . '%';
    if ($score >= 65.0) {
        return ['bg-danger', 'High (' . $formatted . ')'];
    }
    if ($score >= 35.0) {
        return ['bg-warning text-dark', 'Medium (' . $formatted . ')'];
    }
    return ['bg-success', 'Low (' . $formatted . ')'];
}

render_header('Dashboard', 'dashboard', $admin);
?>

<!-- KPI Row -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="ga-card p-3 h-100">
      <div class="ga-kpi-label">Active Borrowed Rentals</div>
      <div class="ga-kpi-value mt-1"><?= $activeBorrowedCount ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="ga-card p-3 h-100">
      <div class="ga-kpi-label">Overdue Rentals</div>
      <div class="ga-kpi-value mt-1<?= $overdueCount > 0 ? ' text-danger' : '' ?>"><?= $overdueCount ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="ga-card p-3 h-100">
      <div class="ga-kpi-label">Today's Revenue</div>
      <div class="ga-kpi-value mt-1"><?= peso($todayRevenue) ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="ga-card p-3 h-100">
      <div class="ga-kpi-label">Low Stock Items</div>
      <div class="ga-kpi-value mt-1<?= $lowStockCount > 0 ? ' text-warning' : '' ?>"><?= $lowStockCount ?></div>
    </div>
  </div>
</div>

<!-- Two-Column Alerts Row -->
<div class="row g-3 mb-4">
  <!-- At-Risk Active Rentals -->
  <div class="col-lg-6">
    <div class="ga-card p-3 h-100 d-flex flex-column">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 ga-serif mb-0">At-Risk Active Rentals</h2>
        <a href="ml_insights.php" class="btn btn-sm btn-outline-dark">ML Insights</a>
      </div>
      <div class="table-responsive flex-grow-1">
        <table class="table table-hover table-sm align-middle small mb-0">
          <thead class="table-light">
            <tr>
              <th>Rental #</th>
              <th>Patron</th>
              <th>Due Date</th>
              <th>Risk</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$atRiskRentals): ?>
              <tr>
                <td colspan="5" class="text-center text-muted py-4">No active borrowed rentals right now.</td>
              </tr>
            <?php endif; ?>
            <?php foreach ($atRiskRentals as $ar): ?>
              <?php [$badgeClass, $badgeLabel] = risk_badge($ar['late_risk']); ?>
              <tr>
                <td class="fw-semibold"><?= e($ar['rental_no']) ?></td>
                <td><?= e($ar['patron_name']) ?></td>
                <td class="<?= (int)$ar['is_overdue'] === 1 ? 'text-danger fw-semibold' : '' ?>">
                  <?= e($ar['due_date']) ?>
                </td>
                <td>
                  <span class="badge <?= e($badgeClass) ?>"><?= e($badgeLabel) ?></span>
                </td>
                <td class="text-end">
                  <a class="btn btn-sm btn-outline-dark" href="receipt.php?id=<?= (int)$ar['id'] ?>">Receipt</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Low Stock Alerts -->
  <div class="col-lg-6">
    <div class="ga-card p-3 h-100 d-flex flex-column">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 ga-serif mb-0">Low Stock Alerts</h2>
        <a href="items.php" class="btn btn-sm btn-outline-dark">Manage Items</a>
      </div>
      <div class="table-responsive flex-grow-1">
        <table class="table table-hover table-sm align-middle small mb-0">
          <thead class="table-light">
            <tr>
              <th>Code</th>
              <th>Item</th>
              <th>Category</th>
              <th class="text-end">Available</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$lowStockItems): ?>
              <tr>
                <td colspan="4" class="text-center text-muted py-4">All active costumes and curios are well stocked.</td>
              </tr>
            <?php endif; ?>
            <?php foreach ($lowStockItems as $item): ?>
              <?php
                $avail = (int)$item['available_qty'];
                $stockBadge = $avail === 0 ? 'bg-danger' : 'bg-warning text-dark';
              ?>
              <tr>
                <td class="fw-semibold"><?= e($item['code']) ?></td>
                <td><?= e($item['name']) ?></td>
                <td class="text-muted"><?= e($item['category']) ?></td>
                <td class="text-end">
                  <span class="badge <?= e($stockBadge) ?>">
                    <?= $avail ?> / <?= (int)$item['total_qty'] ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Recent Rentals Table -->
<div class="ga-card p-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h6 ga-serif mb-0">Recent Rentals</h2>
    <a href="transactions.php" class="btn btn-sm btn-ga">View All Transactions</a>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle small mb-0">
      <thead class="table-light">
        <tr>
          <th>Rental #</th>
          <th>Patron</th>
          <th>Venue</th>
          <th>Due Date</th>
          <th>Total</th>
          <th>Status</th>
          <th class="text-end">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$recentRentals): ?>
          <tr>
            <td colspan="7" class="text-center text-muted py-4">No rental transactions recorded yet.</td>
          </tr>
        <?php endif; ?>
        <?php foreach ($recentRentals as $r): ?>
          <tr>
            <td>
              <div class="fw-semibold"><?= e($r['rental_no']) ?></div>
              <div class="text-muted" style="font-size: 0.75rem;">Staff: <?= e($r['staff_name']) ?></div>
            </td>
            <td><?= e($r['patron_name']) ?></td>
            <td><?= e($r['event_venue']) ?></td>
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
            <td class="text-end">
              <a class="btn btn-sm btn-outline-dark" href="receipt.php?id=<?= (int)$r['id'] ?>">Receipt</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php render_footer(); ?>
