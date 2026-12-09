<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

start_app_session();
if (admin_user() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';
$username = '';
try {
    $adminCount = (int) database()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    if ($adminCount === 0 && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        header('Location: setup_admin.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
            $error = 'Your session expired. Refresh the page and try again.';
        } else {
            $statement = database()->prepare('SELECT id, username, password_hash FROM admins WHERE username = :username LIMIT 1');
            $statement->execute([':username' => $username]);
            $admin = $statement->fetch();
            if (!$admin || !password_verify($password, $admin['password_hash'])) {
                $error = 'Username or password is incorrect.';
            } else {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int) $admin['id'];
                $_SESSION['admin_username'] = (string) $admin['username'];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header('Location: index.php');
                exit;
            }
        }
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        header('Allow: GET, POST');
        exit('Method not allowed.');
    }
} catch (PDOException $exception) {
    error_log('ClickAssist login database error: ' . $exception->getMessage());
    http_response_code(503);
    $error = 'Database unavailable. Check that MySQL is running and the database is configured.';
}
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#f3f4ef">
  <title>Admin login | SMART HELP</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/styles.css?v=20261210-v21">
</head>
<body class="auth-page">
  <main class="auth-card">
    <a class="auth-brand" href="login.php" style="display:inline-flex;align-items:center;gap:10px;">
      <span class="brand-mark" aria-hidden="true" style="color:#518526;width:26px;height:24px;">
        <svg viewBox="0 0 500 460" fill="currentColor">
          <path d="M125 24 C180 50 240 80 270 95 C230 85 170 60 125 35 Z" opacity="0.95" />
          <path fill-rule="evenodd" d="M28 48 L128 24 L128 410 L28 380 Z M45 92 H103 A3 3 0 0 1 106 95 V119 A3 3 0 0 1 103 122 H45 A3 3 0 0 1 42 119 V95 A3 3 0 0 1 45 92 Z M72 325 A11 11 0 1 0 72 347 A11 11 0 1 0 72 325 Z" />
          <polygon points="128,24 270,95 270,340 128,410" />
          <path d="M128,410 C160,390 185,370 200,360 C175,380 150,398 128,410 Z" opacity="0.9" />
          <ellipse cx="305" cy="338" rx="58" ry="22" />
          <rect x="293" y="295" width="24" height="35" rx="2" />
          <path fill-rule="evenodd" d="M183 125 H427 A8 8 0 0 1 435 133 V292 A8 8 0 0 1 427 300 H183 A8 8 0 0 1 175 292 V133 A8 8 0 0 1 183 125 Z M190 136 H420 A4 4 0 0 1 424 140 V284 A4 4 0 0 1 420 288 H190 A4 4 0 0 1 186 284 V140 A4 4 0 0 1 190 136 Z" />
          <path d="M192 142 Q230 142 270 142 C200 170 192 230 192 280 Z" opacity="0.35" />
          <polygon points="198,370 415,370 380,446 175,446" />
          <path d="M185,454 L370,454" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
        </svg>
      </span>
      <span>SMART HELP<span>.</span></span>
    </a>
    <p class="auth-kicker">ADMIN ACCESS</p>
    <h1>Sign in</h1>
    <?php if ($error !== ''): ?><p class="auth-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p><?php endif; ?>
    <form method="post" action="login.php">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <label for="username">Admin username</label>
      <input id="username" name="username" type="text" autocomplete="username" required maxlength="64" value="<?= htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
      <label for="password">Password</label>
      <div class="password-field">
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button type="button" class="password-toggle" aria-label="Show password" aria-controls="password" aria-pressed="false">
          <svg class="icon-show" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
          <svg class="icon-hide" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.6 5.1A10.4 10.4 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-2.7 3.6M6.6 6.6C3.8 8.4 2 12 2 12s3.6 7 10 7a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/><path d="m2 2 20 20"/></svg>
        </button>
      </div>
      <button type="submit">Sign in</button>
    </form>
  </main>
  <script>
    document.querySelectorAll('.password-toggle').forEach(function (toggle) {
      var input = document.getElementById(toggle.getAttribute('aria-controls'));
      toggle.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', String(show));
        toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        input.focus();
      });
    });
  </script>
</body>
</html>
