<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/common.php';
$admin = require_admin_page();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $cnt = $pdo->prepare('SELECT COUNT(*) FROM rentals WHERE patron_id = ?');
        $cnt->execute([$id]);
        if ((int)$cnt->fetchColumn() > 0) {
            set_flash('danger', 'Cannot delete patron with existing rental records.');
        } else {
            $pdo->prepare('DELETE FROM patrons WHERE id = ?')->execute([$id]);
            set_flash('success', 'Patron deleted successfully.');
        }
        header('Location: patrons.php');
        exit;
    }

    if ($action === 'save') {
        $id          = (int)($_POST['id'] ?? 0);
        $patronNo    = strtoupper(trim((string)($_POST['patron_no'] ?? '')));
        $fullName    = trim((string)($_POST['full_name'] ?? ''));
        $affiliation = trim((string)($_POST['affiliation'] ?? ''));
        $contactNo   = trim((string)($_POST['contact_no'] ?? ''));

        $dup = $pdo->prepare('SELECT id FROM patrons WHERE patron_no = ? AND id <> ? LIMIT 1');
        $dup->execute([$patronNo, $id]);

        if ($patronNo === '' || $fullName === '') {
            set_flash('danger', 'Patron ID and full name are required.');
        } elseif ($dup->fetch()) {
            set_flash('danger', 'Patron ID already exists.');
        } elseif ($id === 0) {
            $pdo->prepare('INSERT INTO patrons (patron_no, full_name, affiliation, contact_no) VALUES (?, ?, ?, ?)')
                ->execute([$patronNo, $fullName, $affiliation ?: null, $contactNo ?: null]);
            set_flash('success', "Patron \"{$fullName}\" added.");
        } else {
            $pdo->prepare('UPDATE patrons SET patron_no=?, full_name=?, affiliation=?, contact_no=? WHERE id=?')
                ->execute([$patronNo, $fullName, $affiliation ?: null, $contactNo ?: null, $id]);
            set_flash('success', "Patron \"{$fullName}\" updated.");
        }
        header('Location: patrons.php');
        exit;
    }
}

$search = trim((string)($_GET['search'] ?? ''));
$sql = 'SELECT * FROM patrons WHERE 1=1';
$params = [];
if ($search !== '') {
    $sql .= ' AND (patron_no LIKE ? OR full_name LIKE ? OR affiliation LIKE ?)';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like];
}
$sql .= ' ORDER BY full_name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$patrons = $stmt->fetchAll();

render_header('Patrons', 'patrons', $admin);
?>
<div class="ga-card p-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form class="d-flex gap-2" method="get">
      <input type="text" name="search" class="form-control form-control-sm" placeholder="Search patron ID, name, troupe..." value="<?= e($search) ?>" style="width: 260px;">
      <button class="btn btn-sm btn-outline-secondary">Search</button>
    </form>
    <button class="btn btn-sm btn-ga" data-bs-toggle="modal" data-bs-target="#patronModal" onclick="openAddPatron()">+ Add Patron</button>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle small mb-0">
      <thead class="table-light">
        <tr><th>Patron ID</th><th>Full Name</th><th>Affiliation / Troupe</th><th>Contact No.</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($patrons as $p): ?>
          <tr>
            <td class="fw-semibold"><?= e($p['patron_no']) ?></td>
            <td><?= e($p['full_name']) ?></td>
            <td><?= e($p['affiliation']) ?></td>
            <td><?= e($p['contact_no']) ?></td>
            <td class="text-nowrap">
              <button class="btn btn-sm btn-outline-primary" onclick='openEditPatron(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
              <form method="post" class="d-inline" onsubmit="return confirm('Delete this patron?');">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="patronModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="patron_id" value="0">
      <div class="modal-header">
        <h5 class="modal-title ga-serif" id="patronModalTitle">Add Patron</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-5">
          <label class="form-label small">Patron ID *</label>
          <input type="text" name="patron_no" id="patron_no" class="form-control form-control-sm" placeholder="PAT-1007" required>
        </div>
        <div class="col-md-7">
          <label class="form-label small">Full Name *</label>
          <input type="text" name="full_name" id="patron_name" class="form-control form-control-sm" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small">Affiliation / Troupe</label>
          <input type="text" name="affiliation" id="patron_affil" class="form-control form-control-sm">
        </div>
        <div class="col-md-6">
          <label class="form-label small">Contact No.</label>
          <input type="text" name="contact_no" id="patron_contact" class="form-control form-control-sm">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sm btn-ga">Save Patron</button>
      </div>
    </form>
  </div>
</div>

<script>
function openAddPatron() {
  document.getElementById('patronModalTitle').textContent = 'Add Patron';
  document.getElementById('patron_id').value = '0';
  document.getElementById('patron_no').value = '';
  document.getElementById('patron_name').value = '';
  document.getElementById('patron_affil').value = '';
  document.getElementById('patron_contact').value = '';
}
function openEditPatron(p) {
  document.getElementById('patronModalTitle').textContent = 'Edit Patron';
  document.getElementById('patron_id').value = p.id;
  document.getElementById('patron_no').value = p.patron_no;
  document.getElementById('patron_name').value = p.full_name;
  document.getElementById('patron_affil').value = p.affiliation || '';
  document.getElementById('patron_contact').value = p.contact_no || '';
  new bootstrap.Modal(document.getElementById('patronModal')).show();
}
</script>
<?php render_footer(); ?>