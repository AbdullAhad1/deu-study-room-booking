<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$next = safe_back($_GET['next'] ?? $_POST['next'] ?? null, 'index.php');
$error = null;
$studentId = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $studentId = trim((string) ($_POST['student_id'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($studentId === '' || $password === '') {
        $error = 'Enter your student ID and password.';
    } else {
        $result = attempt_login($studentId, $password);
        if (is_array($result)) {
            redirect($next);
        }
        $error = $result;
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · <?= e(APP_NAME) ?></title>
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css">
<link rel="stylesheet" href="assets/css/app.css?v=<?= e(APP_VERSION) ?>">
</head>
<body class="auth-body">
  <main class="auth-card">
    <div class="auth-brand">
      <img src="assets/img/emblem.svg" alt="" width="40" height="40">
      <div>
        <strong>Dong-eui University</strong>
        <span>Study Room Booking</span>
      </div>
    </div>

    <h1>Sign in</h1>
    <p class="muted">Use your student portal ID and password.</p>

    <?php if ($error): ?>
      <div class="alert alert-error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <form method="post" class="stack" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <label class="field">
        <span class="field-label">Student ID</span>
        <input type="text" name="student_id" value="<?= e($studentId) ?>" inputmode="numeric" autocomplete="username" required autofocus>
      </label>
      <label class="field">
        <span class="field-label">Password</span>
        <input type="password" name="password" autocomplete="current-password" required>
      </label>
      <button type="submit" class="btn btn-primary btn-block">Sign in</button>
    </form>

    <p class="auth-foot muted small">
      Trouble signing in? Contact the help desk at
      <a href="mailto:<?= e(HELPDESK_EMAIL) ?>"><?= e(HELPDESK_EMAIL) ?></a>.
    </p>

    <?php if (APP_ENV === 'development'): ?>
      <p class="dev-hint small">Demo account: <code>20241234</code> / <code>deu1234!</code></p>
    <?php endif; ?>
  </main>
</body>
</html>
