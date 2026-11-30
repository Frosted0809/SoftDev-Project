<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/common.php';

if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin') {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username and password are required.';
    } else {
        $stmt = db()->prepare('SELECT id, full_name, username, password_hash, role, status FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid username or password.';
        } elseif ($user['status'] !== 'active') {
            $error = 'Your account is disabled. Contact the administrator.';
        } elseif ($user['role'] !== 'admin') {
            $error = 'Only administrator accounts can access this portal.';
        } else {
            db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['role']    = $user['role'];
            header('Location: dashboard.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Login — Grimwald Atelier</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/admin.css" rel="stylesheet">
  <link rel="icon" type="image/svg+xml" href="../assets/logo.svg">
</head>
<body class="ga-login-bg d-flex align-items-center justify-content-center p-3">
  <div class="card shadow-lg border-0" style="max-width: 410px; width: 100%; border-radius: 12px;">
    <div class="card-body p-4 p-md-5">
      <div class="text-center mb-4">
        <div class="ga-serif fw-bold fs-3" style="color: var(--ga-emerald);">Grimwald Atelier</div>
        <div class="text-muted small">Theatrical Costume &amp; Curio Rental House — Admin Portal</div>
      </div>

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Username</label>
          <input type="text" name="username" class="form-control" value="<?= e($username) ?>" required autofocus>
        </div>
        <div class="mb-4">
          <label class="form-label small fw-semibold">Password</label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-ga w-100 py-2">Log In</button>
      </form>

      <div class="text-center text-muted mt-3" style="font-size: 0.78rem;">
        Only administrator accounts can access this portal.
      </div>
    </div>
  </div>
</body>
</html>