<?php
declare(strict_types=1);

// Load shared DB connection & session helper without JSON error handler overriding HTML pages
$configPath = __DIR__ . '/../../api/config.local.php';
if (!file_exists($configPath)) {
    die('Missing api/config.local.php. Copy api/config.local.example.php first.');
}
$APP_CONFIG = require $configPath;

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function db(): PDO
{
    static $pdo = null;
    global $APP_CONFIG;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dbCfg = $APP_CONFIG['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $dbCfg['host'],
        $dbCfg['port'],
        $dbCfg['name'],
        $dbCfg['charset']
    );
    $pdo = new PDO($dsn, $dbCfg['user'], $dbCfg['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    return $pdo;
}

function e(mixed $val): string
{
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function peso(float|int|string|null $amount): string
{
    return '₱' . number_format((float)($amount ?? 0), 2);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $posted = (string)($_POST['csrf_token'] ?? '');
    if ($posted === '' || !hash_equals($_SESSION['csrf_token'] ?? '', $posted)) {
        set_flash('danger', 'Security check failed (invalid CSRF token). Please try again.');
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function require_admin_page(): array
{
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }

    $stmt = db()->prepare('SELECT id, full_name, username, role, status FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'active' || $user['role'] !== 'admin') {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }

    return $user;
}

function render_header(string $title, string $activeNav, array $admin): void
{
    $flash = get_flash();
    $navItems = [
        'dashboard'    => ['Dashboard', 'dashboard.php'],
        'transactions' => ['Transactions', 'transactions.php'],
        'items'        => ['Costumes & Curios', 'items.php'],
        'patrons'      => ['Patrons', 'patrons.php'],
        'reports'      => ['Sales Reports', 'reports.php'],
        'users'        => ['User Accounts', 'users.php'],
        'ml'           => ['ML Risk Insights', 'ml_insights.php'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?> — Grimwald Atelier</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/admin.css" rel="stylesheet">
  <link rel="icon" type="image/svg+xml" href="../assets/logo.svg">
</head>
<body>
<div class="d-flex">
  <aside class="ga-sidebar p-3 d-flex flex-column no-print">
    <div class="ga-brand pb-3 mb-3">
      <div class="ga-brand-title ga-serif">Grimwald Atelier</div>
      <div class="small text-white-50">Theatrical Costume &amp; Curio House</div>
    </div>
    <nav class="nav flex-column ga-nav flex-grow-1">
      <?php foreach ($navItems as $key => [$label, $href]): ?>
        <a class="nav-link <?= $activeNav === $key ? 'active' : '' ?>" href="<?= e($href) ?>">
          <?= e($label) ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="pt-3 border-top border-secondary">
      <a class="btn btn-outline-warning btn-sm w-100" href="logout.php">Log Out</a>
    </div>
  </aside>

  <div class="flex-grow-1 d-flex flex-column min-vh-100">
    <header class="ga-topbar px-4 py-3 d-flex justify-content-between align-items-center no-print">
      <h1 class="h4 mb-0 ga-serif"><?= e($title) ?></h1>
      <div class="small text-muted">
        Logged in as <strong class="text-dark"><?= e($admin['full_name']) ?></strong> (Administrator)
      </div>
    </header>

    <main class="p-4 flex-grow-1">
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show no-print" role="alert">
          <?= e($flash['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>
    <?php
}

function render_footer(): void
{
    $showAssistant = !empty($_SESSION['user_id']);
    ?>
    </main>
  </div>
</div>

<?php if ($showAssistant): ?>
<div class="no-print" id="gaAssistantRoot">
  <button
    type="button"
    id="gaChatFab"
    class="ga-chat-fab"
    aria-expanded="false"
    aria-controls="gaChatPanel"
  >
    <span class="ga-chat-fab-dot" aria-hidden="true"></span>
    <span>Grimwald Assistant</span>
  </button>

  <section
    id="gaChatPanel"
    class="ga-chat-panel"
    role="dialog"
    aria-label="Grimwald Assistant"
    aria-hidden="true"
  >
    <header class="ga-chat-header">
      <div>
        <div class="ga-chat-title ga-serif">Grimwald Assistant</div>
        <div class="ga-chat-subtitle">Live Atelier Operations &amp; Policy Helper</div>
      </div>
      <button
        type="button"
        id="gaChatClose"
        class="ga-chat-close"
        aria-label="Close Grimwald Assistant"
      >&times;</button>
    </header>

    <div id="gaChatMessages" class="ga-chat-messages" aria-live="polite">
      <div class="ga-chat-msg ga-chat-msg-bot">
        <div class="ga-chat-bubble">Welcome to Grimwald Atelier. Ask me about overdue rentals, low stock, revenue summaries, ML risk insights, patron history, or store policies.</div>
      </div>
    </div>

    <div class="ga-chat-chips" aria-label="Quick prompts">
      <button type="button" class="ga-chat-chip" data-prompt="Overdue rentals?">Overdue rentals?</button>
      <button type="button" class="ga-chat-chip" data-prompt="Low stock items?">Low stock items?</button>
      <button type="button" class="ga-chat-chip" data-prompt="Today's revenue?">Today's revenue?</button>
      <button type="button" class="ga-chat-chip" data-prompt="High-risk rentals?">High-risk rentals?</button>
    </div>

    <form id="gaChatForm" class="ga-chat-form" autocomplete="off">
      <input
        type="text"
        id="gaChatInput"
        class="form-control form-control-sm"
        maxlength="400"
        placeholder="Ask about rentals, stock, revenue..."
        aria-label="Ask Grimwald Assistant"
        required
      >
      <button type="submit" id="gaChatSend" class="btn btn-ga btn-sm px-3">Send</button>
    </form>
  </section>
</div>

<script>
(function () {
  'use strict';

  const fab = document.getElementById('gaChatFab');
  const panel = document.getElementById('gaChatPanel');
  const closeBtn = document.getElementById('gaChatClose');
  const messagesEl = document.getElementById('gaChatMessages');
  const form = document.getElementById('gaChatForm');
  const input = document.getElementById('gaChatInput');
  const sendBtn = document.getElementById('gaChatSend');
  const chips = document.querySelectorAll('.ga-chat-chip');

  if (!fab || !panel || !messagesEl || !form || !input || !sendBtn) {
    return;
  }

  let isSending = false;

  function setPanelOpen(open) {
    panel.classList.toggle('is-open', open);
    panel.setAttribute('aria-hidden', open ? 'false' : 'true');
    fab.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      input.focus();
      messagesEl.scrollTop = messagesEl.scrollHeight;
    }
  }

  function appendMessage(role, text, badgeInfo) {
    const wrapper = document.createElement('div');
    wrapper.className = 'ga-chat-msg ga-chat-msg-' + role;

    const bubble = document.createElement('div');
    bubble.className = 'ga-chat-bubble';
    bubble.textContent = text;
    wrapper.appendChild(bubble);

    if (badgeInfo && badgeInfo.label) {
      const badge = document.createElement('span');
      badge.className = 'ga-chat-badge ' + (badgeInfo.className || '');
      badge.textContent = badgeInfo.label;
      wrapper.appendChild(badge);
    }

    messagesEl.appendChild(wrapper);
    messagesEl.scrollTop = messagesEl.scrollHeight;
    return wrapper;
  }

  function setBusy(busy) {
    isSending = busy;
    input.disabled = busy;
    sendBtn.disabled = busy;
    sendBtn.textContent = busy ? '...' : 'Send';
    chips.forEach(function (chip) {
      chip.disabled = busy;
    });
  }

  async function askQuestion(rawText) {
    const question = String(rawText || '').trim();
    if (!question || isSending) {
      return;
    }

    appendMessage('user', question);
    input.value = '';
    setBusy(true);

    const thinkingNode = appendMessage('bot', 'Consulting Grimwald records...');

    try {
      const response = await fetch('../api/chat/ask.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({ question: question })
      });

      let payload = null;
      try {
        payload = await response.json();
      } catch (parseErr) {
        payload = null;
      }

      thinkingNode.remove();

      if (response.status === 429) {
        const msg = (payload && payload.message) ? payload.message : 'Too many requests. Please wait a minute before asking again.';
        appendMessage('error', msg);
        return;
      }

      if (response.status === 401) {
        appendMessage('error', 'Your session has expired. Please reload and log in again.');
        return;
      }

      if (!response.ok || !payload || !payload.success || !payload.data) {
        const errMsg = (payload && payload.message) ? payload.message : 'Unable to reach Grimwald Assistant right now.';
        appendMessage('error', errMsg);
        return;
      }

      const answer = String(payload.data.answer || 'No response received.');
      const source = payload.data.source === 'gemini' ? 'gemini' : 'fallback';
      const badgeInfo = source === 'gemini'
        ? { label: 'Gemini AI', className: 'ga-chat-badge-gemini' }
        : { label: 'SQL Fallback', className: 'ga-chat-badge-fallback' };

      appendMessage('bot', answer, badgeInfo);
    } catch (networkErr) {
      thinkingNode.remove();
      appendMessage('error', 'Connection error. Please verify the local server is running and try again.');
    } finally {
      setBusy(false);
      input.focus();
    }
  }

  fab.addEventListener('click', function () {
    setPanelOpen(!panel.classList.contains('is-open'));
  });

  if (closeBtn) {
    closeBtn.addEventListener('click', function () {
      setPanelOpen(false);
    });
  }

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && panel.classList.contains('is-open')) {
      setPanelOpen(false);
    }
  });

  chips.forEach(function (chip) {
    chip.addEventListener('click', function () {
      const promptText = chip.getAttribute('data-prompt') || chip.textContent;
      askQuestion(promptText);
    });
  });

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    askQuestion(input.value);
  });
})();
</script>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
    <?php
}