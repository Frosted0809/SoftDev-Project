<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$targetUrl = (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin')
    ? 'admin/dashboard.php'
    : 'admin/login.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Grimwald Atelier</title>
  <link rel="icon" type="image/svg+xml" href="assets/logo.svg">
  <link rel="stylesheet" href="assets/splash.css">
</head>
<body class="ga-splash-body" onclick="skipSplash()" title="Click anywhere to continue">
  <div class="ga-splash-card">
    <img src="assets/logo.svg" alt="Grimwald Atelier Crest" class="ga-splash-logo">
    <h1 class="ga-splash-title">Grimwald Atelier</h1>
    <p class="ga-splash-tagline">Curate. Lend. Return.</p>
    <div class="ga-progress-track">
      <div class="ga-progress-bar"></div>
    </div>
    <p class="ga-skip-hint">Click anywhere to continue</p>
  </div>

  <script>
    const targetUrl = <?= json_encode($targetUrl) ?>;

    // Show splash once per browser session (unless ?replay=1 is passed for screenshots)
    const forceReplay = new URLSearchParams(window.location.search).get('replay') === '1';
    if (!forceReplay && sessionStorage.getItem('ga_splash_seen') === '1') {
      window.location.replace(targetUrl);
    }

    let redirected = false;
    function skipSplash() {
      if (redirected) return;
      redirected = true;
      sessionStorage.setItem('ga_splash_seen', '1');
      window.location.replace(targetUrl);
    }

    const timer = setTimeout(skipSplash, 2000);
    window.addEventListener('beforeunload', () => clearTimeout(timer));
  </script>
</body>
</html>