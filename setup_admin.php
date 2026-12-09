<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

start_app_session();
$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddress, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Initial admin setup is available from this computer only.');
}

$error = '';
$username = '';
try {
    $pdo = database();
    if ((int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0) {
        header('Location: login.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirmation = (string) ($_POST['password_confirmation'] ?? '');
        if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
            $error = 'Your session expired. Refresh the page and try again.';
        } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,64}$/', $username)) {
            $error = 'Username must be 3–64 characters using letters, numbers, dots, dashes, or underscores.';
        } elseif (strlen($password) < 12) {
            $error = 'Use a password with at least 12 characters.';
        } elseif (!hash_equals($password, $confirmation)) {
            $error = 'The passwords do not match.';
        } else {
            $statement = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (:username, :password_hash)');
            $statement->execute([
                ':username' => $username,
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            header('Location: login.php?created=1');
            exit;
        }
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        header('Allow: GET, POST');
        exit('Method not allowed.');
    }
} catch (PDOException $exception) {
    error_log('ClickAssist admin setup database error: ' . $exception->getMessage());
    http_response_code(503);
    $error = 'Database unavailable. Import database/schema.sql and check the MySQL configuration.';
}
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#f3f4ef">
  <title>Create first admin | SMART HELP</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/styles.css?v=20261011-v1">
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
    <p class="auth-kicker">FIRST-TIME SETUP</p>
    <h1>Create the administrator</h1>
    <p class="auth-description">This one-time setup is restricted to this computer. Choose a strong password and keep it private.</p>
    <?php if ($error !== ''): ?><p class="auth-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p><?php endif; ?>
    <form method="post" action="setup_admin.php">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <label for="username">Admin username</label>
      <input id="username" name="username" type="text" autocomplete="username" required minlength="3" maxlength="64" value="<?= htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
      <label for="password">Password (at least 12 characters)</label>
      <input id="password" name="password" type="password" autocomplete="new-password" required minlength="12">
      <label for="password_confirmation">Confirm password</label>
      <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="12">
      <button type="submit">Create admin account</button>
    </form>
  </main>
</body>
</html>
