<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/common.php';
$admin = require_admin_page();
$pdo = db();

// Handle Add / Edit / Delete POST actions (mirrors api/items rules)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $active = $pdo->prepare('SELECT COUNT(*) FROM rental_items ri INNER JOIN rentals r ON r.id = ri.rental_id WHERE ri.item_id = ? AND r.status = "Borrowed"');
        $active->execute([$id]);
        if ((int)$active->fetchColumn() > 0) {
            set_flash('danger', 'Cannot delete item because it is currently rented out.');
        } else {
            $hist = $pdo->prepare('SELECT COUNT(*) FROM rental_items WHERE item_id = ?');
            $hist->execute([$id]);
            if ((int)$hist->fetchColumn() > 0) {
                set_flash('danger', 'Item has existing rental history and cannot be deleted. Mark it inactive instead.');
            } else {
                $pdo->prepare('DELETE FROM items WHERE id = ?')->execute([$id]);
                set_flash('success', 'Item deleted successfully.');
            }
        }
        header('Location: items.php');
        exit;
    }

    if ($action === 'save') {
        $id        = (int)($_POST['id'] ?? 0);
        $code      = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name      = trim((string)($_POST['name'] ?? ''));
        $category  = trim((string)($_POST['category'] ?? ''));
        $serialNo  = trim((string)($_POST['serial_no'] ?? ''));
        $rate      = (float)($_POST['daily_rate'] ?? 0);
        $lateFee   = (float)($_POST['late_fee_per_day'] ?? 0);
        $totalQty  = (int)($_POST['total_qty'] ?? -1);
        $condition = (string)($_POST['item_condition'] ?? 'Good');
        $status    = (string)($_POST['status'] ?? 'active');

        $dup = $pdo->prepare('SELECT id FROM items WHERE code = ? AND id <> ? LIMIT 1');
        $dup->execute([$code, $id]);

        if ($code === '' || $name === '' || $category === '') {
            set_flash('danger', 'Code, name, and category are required.');
        } elseif ($rate <= 0) {
            set_flash('danger', 'Rate must be greater than 0.');
        } elseif ($lateFee < 0 || $totalQty < 0) {
            set_flash('danger', 'Late fee and total quantity cannot be negative.');
        } elseif ($dup->fetch()) {
            set_flash('danger', 'Item code already exists.');
        } elseif ($id === 0) {
            $stmt = $pdo->prepare(
                'INSERT INTO items (code, name, category, serial_no, daily_rate, late_fee_per_day, total_qty, available_qty, item_condition, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$code, $name, $category, $serialNo ?: null, $rate, $lateFee, $totalQty, $totalQty, $condition, $status]);
            set_flash('success', "Item \"{$name}\" was added successfully.");
        } else {
            $cur = $pdo->prepare('SELECT total_qty, available_qty FROM items WHERE id = ?');
            $cur->execute([$id]);
            $row = $cur->fetch();
            $unitsOut = $row ? ((int)$row['total_qty'] - (int)$row['available_qty']) : 0;

            if ($totalQty < $unitsOut) {
                set_flash('danger', "Total quantity cannot be less than the {$unitsOut} unit(s) currently rented out.");
            } else {
                $newAvail = $totalQty - $unitsOut;
                $upd = $pdo->prepare(
                    'UPDATE items SET code=?, name=?, category=?, serial_no=?, daily_rate=?, late_fee_per_day=?, total_qty=?, available_qty=?, item_condition=?, status=? WHERE id=?'
                );
                $upd->execute([$code, $name, $category, $serialNo ?: null, $rate, $lateFee, $totalQty, $newAvail, $condition, $status, $id]);
                set_flash('success', "Item \"{$name}\" was updated successfully.");
            }
        }
        header('Location: items.php');
        exit;
    }
}

$search = trim((string)($_GET['search'] ?? ''));
$sql = 'SELECT * FROM items WHERE 1=1';
$params = [];
if ($search !== '') {
    $sql .= ' AND (code LIKE ? OR name LIKE ? OR category LIKE ?)';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like];
}
$sql .= ' ORDER BY code ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

render_header('Costumes & Curios', 'items', $admin);
?>
<div class="ga-card p-3 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form class="d-flex gap-2" method="get">
      <input type="text" name="search" class="form-control form-control-sm" placeholder="Search code, name, category..." value="<?= e($search) ?>" style="width: 260px;">
      <button class="btn btn-sm btn-outline-secondary">Search</button>
    </form>
    <button class="btn btn-sm btn-ga" data-bs-toggle="modal" data-bs-target="#itemModal" onclick="openAddItem()">+ Add Item</button>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle small mb-0">
      <thead class="table-light">
        <tr>
          <th>Code</th><th>Name</th><th>Category</th><th>Daily Rate</th>
          <th>Late Fee/Day</th><th>Stock (Avail/Total)</th><th>Condition</th><th>Status</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td class="fw-semibold"><?= e($it['code']) ?></td>
            <td><?= e($it['name']) ?></td>
            <td><?= e($it['category']) ?></td>
            <td><?= peso($it['daily_rate']) ?></td>
            <td><?= peso($it['late_fee_per_day']) ?></td>
            <td><?= (int)$it['available_qty'] ?> / <?= (int)$it['total_qty'] ?></td>
            <td><?= e($it['item_condition']) ?></td>
            <td>
              <span class="badge bg-<?= $it['status'] === 'active' ? 'success' : 'secondary' ?>"><?= e(ucfirst($it['status'])) ?></span>
            </td>
            <td class="text-nowrap">
              <button class="btn btn-sm btn-outline-primary" onclick='openEditItem(<?= json_encode($it, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
              <form method="post" class="d-inline" onsubmit="return confirm('Delete this item?');">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add / Edit Item Modal -->
<div class="modal fade" id="itemModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="item_id" value="0">
      <div class="modal-header">
        <h5 class="modal-title ga-serif" id="itemModalTitle">Add Item</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-4">
          <label class="form-label small">Code *</label>
          <input type="text" name="code" id="item_code" class="form-control form-control-sm" placeholder="GA-011" required>
        </div>
        <div class="col-md-8">
          <label class="form-label small">Item Name *</label>
          <input type="text" name="name" id="item_name" class="form-control form-control-sm" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small">Category *</label>
          <select name="category" id="item_category" class="form-select form-select-sm" required>
            <option>Cloaks &amp; Attire</option>
            <option>Lighting</option>
            <option>Tomes &amp; Props</option>
            <option>Heavy Curios</option>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label small">Serial No.</label>
          <input type="text" name="serial_no" id="item_serial" class="form-control form-control-sm">
        </div>
        <div class="col-md-4">
          <label class="form-label small">Daily Rate (₱) *</label>
          <input type="number" step="0.01" name="daily_rate" id="item_rate" class="form-control form-control-sm" required>
        </div>
        <div class="col-md-4">
          <label class="form-label small">Late Fee/Day (₱)</label>
          <input type="number" step="0.01" name="late_fee_per_day" id="item_late" class="form-control form-control-sm" value="50.00">
        </div>
        <div class="col-md-4">
          <label class="form-label small">Total Qty *</label>
          <input type="number" name="total_qty" id="item_qty" class="form-control form-control-sm" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small">Condition</label>
          <select name="item_condition" id="item_condition" class="form-select form-select-sm">
            <option>Mint</option><option>Good</option><option>Aged</option><option>Needs repair</option>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label small">Status</label>
          <select name="status" id="item_status" class="form-select form-select-sm">
            <option value="active">Active</option><option value="inactive">Inactive</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sm btn-ga">Save Item</button>
      </div>
    </form>
  </div>
</div>

<script>
function openAddItem() {
  document.getElementById('itemModalTitle').textContent = 'Add Catalog Item';
  document.getElementById('item_id').value = '0';
  document.getElementById('item_code').value = '';
  document.getElementById('item_name').value = '';
  document.getElementById('item_serial').value = '';
  document.getElementById('item_rate').value = '';
  document.getElementById('item_late').value = '50.00';
  document.getElementById('item_qty').value = '1';
  document.getElementById('item_condition').value = 'Good';
  document.getElementById('item_status').value = 'active';
}
function openEditItem(it) {
  document.getElementById('itemModalTitle').textContent = 'Edit Catalog Item';
  document.getElementById('item_id').value = it.id;
  document.getElementById('item_code').value = it.code;
  document.getElementById('item_name').value = it.name;
  document.getElementById('item_category').value = it.category;
  document.getElementById('item_serial').value = it.serial_no || '';
  document.getElementById('item_rate').value = it.daily_rate;
  document.getElementById('item_late').value = it.late_fee_per_day;
  document.getElementById('item_qty').value = it.total_qty;
  document.getElementById('item_condition').value = it.item_condition;
  document.getElementById('item_status').value = it.status;
  new bootstrap.Modal(document.getElementById('itemModal')).show();
}
</script>
<?php render_footer(); ?>