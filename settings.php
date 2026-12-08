<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$pdo = db();
$uid = (int) $user['id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $section = (string) ($_POST['section'] ?? '');

    switch ($section) {
        case 'profile':
            $email = trim((string) ($_POST['email'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Enter a valid email address.';
            }
            if ($phone !== '' && !preg_match('/^0\d{1,2}-?\d{3,4}-?\d{4}$/', $phone)) {
                $errors['phone'] = 'Use a Korean number such as 010-1234-5678.';
            }
            if (!$errors) {
                $dupe = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
                $dupe->execute([$email, $uid]);
                if ($dupe->fetchColumn()) {
                    $errors['email'] = 'That email is already used by another account.';
                }
            }
            if (!$errors) {
                $pdo->prepare('UPDATE users SET email = ?, phone = ? WHERE id = ?')->execute([$email, $phone ?: null, $uid]);
                flash('success', 'Contact details saved.');
                redirect('settings.php');
            }
            break;

        case 'password':
            $current = (string) ($_POST['current_password'] ?? '');
            $new = (string) ($_POST['new_password'] ?? '');
            $confirm = (string) ($_POST['confirm_password'] ?? '');
            if (!password_verify($current, $user['password_hash'])) {
                $errors['current_password'] = 'Current password is incorrect.';
            }
            if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
                $errors['new_password'] = 'Use at least 8 characters with letters and numbers.';
            } elseif ($new !== $confirm) {
                $errors['confirm_password'] = 'Passwords do not match.';
            }
            if (!$errors) {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
                session_regenerate_id(true);
                flash('success', 'Password changed.');
                redirect('settings.php');
            }
            break;

        case 'notifications':
            $pdo->prepare('UPDATE users SET notify_email = ?, notify_push = ?, notify_sms = ? WHERE id = ?')->execute([
                (int) !empty($_POST['notify_email']),
                (int) !empty($_POST['notify_push']),
                (int) !empty($_POST['notify_sms']),
                $uid,
            ]);
            flash('success', 'Notification preferences saved.');
            redirect('settings.php');

        case 'display':
            $floor = (int) ($_POST['default_floor'] ?? 3);
            if (!in_array($floor, FLOORS, true)) {
                $floor = 3;
            }
            $pdo->prepare('UPDATE users SET dark_mode = ?, default_floor = ? WHERE id = ?')
                ->execute([(int) !empty($_POST['dark_mode']), $floor, $uid]);
            flash('success', 'Display preferences saved.');
            redirect('settings.php');
    }
}

$stats = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN status = 'completed' THEN TIME_TO_SEC(TIMEDIFF(end_time, start_time)) END), 0) / 60 AS minutes_used,
        SUM(status = 'no_show') AS no_shows
       FROM bookings
      WHERE user_id = ? AND booking_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
);
$stats->execute([$uid]);
$month = $stats->fetch();

$err = static fn(string $k): string => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
$val = static fn(string $k, ?string $fallback): string => e(isset($_POST[$k]) ? (string) $_POST[$k] : (string) $fallback);

$page = ['title' => 'Settings', 'subtitle' => 'Account, notifications and display preferences', 'active' => 'settings'];
require __DIR__ . '/views/layout_top.php';
?>

<div class="settings-grid">
  <div class="stack-lg">
    <section class="card profile-card">
      <span class="avatar avatar-lg"><?= e(initials($user['name'])) ?></span>
      <h2><?= e($user['name']) ?></h2>
      <p class="muted small"><?= e($user['department']) ?><?= $user['year_level'] ? ' · ' . e(ordinal((int) $user['year_level'])) . ' year' : '' ?></p>
      <p class="muted small">Student ID <?= e($user['student_id']) ?></p>
      <dl class="profile-stats">
        <div><dt>This month</dt><dd><?= (int) $month['total'] ?> <span>bookings</span></dd></div>
        <div><dt>Time used</dt><dd><?= e(fmt_duration((int) $month['minutes_used'])) ?></dd></div>
        <div><dt>No-shows</dt><dd><?= (int) $month['no_shows'] ?></dd></div>
      </dl>
    </section>

    <section class="card">
      <div class="card-head"><h2>Account</h2></div>
      <form method="post" class="stack" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="section" value="profile">
        <label class="field">
          <span class="field-label">Name</span>
          <input type="text" value="<?= e($user['name']) ?>" disabled>
          <span class="field-hint">Synced from the student portal.</span>
        </label>
        <label class="field">
          <span class="field-label">Email</span>
          <input type="email" name="email" value="<?= $val('email', $user['email']) ?>" required autocomplete="email">
          <?= $err('email') ?>
        </label>
        <label class="field">
          <span class="field-label">Phone</span>
          <input type="tel" name="phone" value="<?= $val('phone', $user['phone']) ?>" placeholder="010-0000-0000" autocomplete="tel">
          <?= $err('phone') ?>
        </label>
        <div><button class="btn btn-primary">Save details</button></div>
      </form>
    </section>
  </div>

  <div class="stack-lg">
    <section class="card">
      <div class="card-head"><h2>Notifications</h2></div>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="section" value="notifications">
        <ul class="setting-list">
          <li>
            <div><strong>Email confirmations</strong><span class="muted small">Receipt when you book, change or cancel</span></div>
            <label class="switch"><input type="checkbox" name="notify_email" value="1"<?= $user['notify_email'] ? ' checked' : '' ?>><span aria-hidden="true"></span><span class="sr-only">Email confirmations</span></label>
          </li>
          <li>
            <div><strong>Push reminders</strong><span class="muted small"><?= CHECKIN_EARLY_MINUTES ?> minutes before check-in opens</span></div>
            <label class="switch"><input type="checkbox" name="notify_push" value="1"<?= $user['notify_push'] ? ' checked' : '' ?>><span aria-hidden="true"></span><span class="sr-only">Push reminders</span></label>
          </li>
          <li>
            <div><strong>SMS reminders</strong><span class="muted small">Sent to your phone number on file</span></div>
            <label class="switch"><input type="checkbox" name="notify_sms" value="1"<?= $user['notify_sms'] ? ' checked' : '' ?>><span aria-hidden="true"></span><span class="sr-only">SMS reminders</span></label>
          </li>
        </ul>
        <button class="btn btn-secondary btn-sm">Save notifications</button>
      </form>
    </section>

    <section class="card">
      <div class="card-head"><h2>Display &amp; preferences</h2></div>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="section" value="display">
        <ul class="setting-list">
          <li>
            <div><strong>Dark mode</strong><span class="muted small">Easier on the eyes at night</span></div>
            <label class="switch"><input type="checkbox" name="dark_mode" value="1"<?= $user['dark_mode'] ? ' checked' : '' ?>><span aria-hidden="true"></span><span class="sr-only">Dark mode</span></label>
          </li>
          <li>
            <div><strong>Default floor</strong><span class="muted small">Floor shown first on the dashboard</span></div>
            <select name="default_floor" class="select-sm">
              <?php foreach (FLOORS as $f): ?>
                <option value="<?= $f ?>"<?= (int) $user['default_floor'] === $f ? ' selected' : '' ?>><?= $f ?>F</option>
              <?php endforeach; ?>
            </select>
          </li>
        </ul>
        <button class="btn btn-secondary btn-sm">Save preferences</button>
      </form>
    </section>

    <section class="card">
      <div class="card-head"><h2>Change password</h2></div>
      <form method="post" class="stack" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="section" value="password">
        <label class="field">
          <span class="field-label">Current password</span>
          <input type="password" name="current_password" autocomplete="current-password" required>
          <?= $err('current_password') ?>
        </label>
        <div class="field-row">
          <label class="field">
            <span class="field-label">New password</span>
            <input type="password" name="new_password" autocomplete="new-password" minlength="8" required>
            <?= $err('new_password') ?>
          </label>
          <label class="field">
            <span class="field-label">Confirm</span>
            <input type="password" name="confirm_password" autocomplete="new-password" required>
            <?= $err('confirm_password') ?>
          </label>
        </div>
        <div><button class="btn btn-secondary">Update password</button></div>
      </form>
    </section>

    <section class="card">
      <div class="card-head"><h2>App info &amp; support</h2></div>
      <dl class="info-list">
        <div><dt>Version</dt><dd><?= e(APP_VERSION) ?></dd></div>
        <div><dt>Operated by</dt><dd><?= e(DEPARTMENT) ?></dd></div>
        <div><dt>Help desk</dt><dd><a href="mailto:<?= e(HELPDESK_EMAIL) ?>"><?= e(HELPDESK_EMAIL) ?></a> · <?= e(HELPDESK_PHONE) ?></dd></div>
      </dl>
    </section>
  </div>
</div>

<?php require __DIR__ . '/views/layout_bottom.php'; ?>
