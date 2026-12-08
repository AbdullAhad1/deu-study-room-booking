<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Service unavailable · <?= htmlspecialchars(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="auth-body">
  <main class="auth-card">
    <h1>We can’t reach the database</h1>
    <p class="muted">The booking service is temporarily unavailable. Please try again in a moment.</p>
    <?php if (!empty($detail)): ?>
      <div class="alert alert-error"><span><strong>Development detail:</strong> <?= htmlspecialchars($detail) ?></span></div>
      <p class="muted small">Check the credentials in <code>config/config.local.php</code> and that you imported <code>database/schema.sql</code>.</p>
    <?php endif; ?>
  </main>
</body>
</html>
