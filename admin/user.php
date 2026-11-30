<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/common.php';
$admin = require_admin_page();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$admin['id']) {
            set_flash('danger', 'You cannot disable your own administrator account.');
        } else {
            $cur = $pdo->prepare('SELECT status FROM users WHERE id = ?');
            $cur->execute([$id]);
            $row = $cur->fetch();
            if ($row) {
                $next = $row['status'] === 'active' ? 'disabled' : 'active';
                $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$next, $id]);
                if ($next === 'disabled') {
                    $pdo->prepare('DELETE FROM api_tokens WHERE user_id = ?')->execute([$id]);
                }
                set_flash('success', "Account status updated to {$next}.");
            }
        }
        header('Location: users.php');
        exit;
    }

    if ($action === 'save') {
        $id       = (int)($_POST['id'] ?? 0);
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role     = (string)($_POST['role'] ?? 'staff');

        $dup = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1');
        $dup->execute([$username, $id]);

        if ($fullName === '' || $username === '') {
            set_flash('danger', 'Full name and username are required.');
        } elseif ($dup->fetch()) {
            set_flash('danger', 'Username already exists.');
        } elseif ($id === 0 && strlen($password) < 6) {
            set_flash('danger', 'Password must be at least 6 characters.');
        } elseif ($id === 0) {
            $pdo->prepare('INSERT INTO users (full_name, username, password_hash, role, status) VALUES (?, ?, ?, ?, "active")')
                ->execute([$fullName, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
            set_flash('success', "User \"{$fullName}\" created.");
        } else {
            if ($password !== '') {
                $pdo->prepare('UPDATE users SET full_name=?, username=?, password_hash=?, role=? WHERE id=?')
                    ->execute([$fullName, $username, password_hash($password, PASSWORD_DEFAULT), $role, $id]);
            } else {
                $pdo->prepare('UPDATE users SET full_name=?, username=?, role=? WHERE id=?')
                    ->execute([$fullName, $username, $role, $id]);
            }
            set_flash('success', "User \"{$fullName}\" updated.");
        }
        header('Location: users.php');
        exit;
    }
}

$users = $pdo->query('SELECT id, full_name, username, role, status, last_login FROM users ORDER BY role ASC, full_name ASC')->fetchAll();

render_header('User Accounts', 'users', $admin);
?>
<div class="ga-card p-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div class="small text-muted">Disabled accounts cannot log in to the Android app.</div>
    <button class="btn btn-sm btn-ga" data-bs-toggle="modal" data-bs-target="#userModal" onclick="openAddUser()">+ Add User</button>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle small mb-0">
      <thead class="table-light">
        <tr><th>Full Name</th><th>Username</th><th>Role</th><th>Platform</th><th>Status</th><th>Last Login</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td class="fw-semibold"><?= e($u['full_name']) ?></td>
            <td><?= e($u['username']) ?></td>
            <td><?= e(ucfirst($u['role'])) ?></td>
            <td><?= $u['role'] === 'admin' ? 'Web' : 'Mobile' ?></td>
            <td><span class="badge bg-<?= $u['status'] === 'active' ? 'success' : 'secondary' ?>"><?= e(ucfirst($u['status'])) ?></span></td>
            <td><?= $u['last_login'] ? e(date('M d, Y g:i A', strtotime($u['last_login']))) : '—' ?></td>
            <td class="text-nowrap">
              <button class="btn btn-sm btn-outline-primary" onclick='openEditUser(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
              <?php if ((int)$u['id'] !== (int)$admin['id']): ?>
                <form method="post" class="d-inline">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn btn-sm btn-outline-<?= $u['status'] === 'active' ? 'danger' : 'success' ?>">
                    <?= $u['status'] === 'active' ? 'Disable' : 'Enable' ?>
                  </button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="userModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="user_id" value="0">
      <div class="modal-header">
        <h5 class="modal-title ga-serif" id="userModalTitle">Add User</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12">
          <label class="form-label small">Full Name *</label>
          <input type="text" name="full_name" id="user_name" class="form-control form-control-sm" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small">Username *</label>
          <input type="text" name="username" id="user_username" class="form-control form-control-sm" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small">Role *</label>
          <select name="role" id="user_role" class="form-select form-select-sm">
            <option value="staff">Staff (Mobile)</option>
            <option value="admin">Administrator (Web)</option>
          </select>
        </div>
        <div class="col-12">
          <label class="form-label small">Password <span class="text-muted" id="pwHint">(min 6 chars)</span></label>
          <input type="password" name="password" id="user_password" class="form-control form-control-sm">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sm btn-ga">Save User</button>
      </div>
    </form>
  </div>
</div>

<script>
function openAddUser() {
  document.getElementById('userModalTitle').textContent = 'Add User Account';
  document.getElementById('user_id').value = '0';
  document.getElementById('user_name').value = '';
  document.getElementById('user_username').value = '';
  document.getElementById('user_role').value = 'staff';
  document.getElementById('user_password').value = '';
  document.getElementById('pwHint').textContent = '(required, min 6 chars)';
}
function openEditUser(u) {
  document.getElementById('userModalTitle').textContent = 'Edit User Account';
  document.getElementById('user_id').value = u.id;
  document.getElementById('user_name').value = u.full_name;
  document.getElementById('user_username').value = u.username;
  document.getElementById('user_role').value = u.role;
  document.getElementById('user_password').value = '';
  document.getElementById('pwHint').textContent = '(leave blank to keep current)';
  new bootstrap.Modal(document.getElementById('userModal')).show();
}
</script>
<?php render_footer(); ?>