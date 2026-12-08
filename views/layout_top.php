<?php
/**
 * Expects: $user (array), $page = ['title' => ..., 'subtitle' => ..., 'active' => ...]
 */
$nav = [
    'home'     => ['index.php', 'Home', 'home'],
    'book'     => ['book.php', 'Book Room', 'plus-cal'],
    'bookings' => ['bookings.php', 'My Bookings', 'list'],
    'notices'  => ['notices.php', 'Notice & Rules', 'megaphone'],
    'settings' => ['settings.php', 'Settings', 'settings'],
];
if (is_admin($user)) {
    $nav['admin'] = ['admin.php', 'Admin', 'shield'];
}
$flashes = take_flashes();
$now = now_dt();
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($page['title']) ?> · <?= e(APP_NAME) ?></title>
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css">
<link rel="stylesheet" href="assets/css/app.css?v=<?= e(APP_VERSION) ?>">
</head>
<body class="<?= !empty($user['dark_mode']) ? 'theme-dark' : '' ?>">
<a class="skip-link" href="#main">Skip to content</a>
<div class="app">
  <aside class="sidebar">
    <a class="brand" href="index.php">
      <img src="assets/img/emblem.svg" alt="" width="34" height="34">
      <span class="brand-text">
        <strong>Dong-eui</strong>
        <span>University</span>
      </span>
    </a>

    <nav class="nav" aria-label="Main">
      <?php foreach ($nav as $key => [$href, $label, $ico]): ?>
        <a href="<?= e($href) ?>" class="nav-link<?= $page['active'] === $key ? ' is-active' : '' ?>"<?= $page['active'] === $key ? ' aria-current="page"' : '' ?>>
          <?= icon($ico) ?><span><?= e($label) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="nav nav-footer">
      <a class="nav-link" href="mailto:<?= e(HELPDESK_EMAIL) ?>?subject=<?= rawurlencode('[Study Room] Support request') ?>">
        <?= icon('help') ?><span>Support</span>
      </a>
      <form method="post" action="logout.php">
        <?= csrf_field() ?>
        <button type="submit" class="nav-link"><?= icon('logout') ?><span>Log out</span></button>
      </form>
    </div>
  </aside>

  <main class="main" id="main">
    <header class="page-header">
      <div>
        <h1><?= e($page['title']) ?></h1>
        <?php if (!empty($page['subtitle'])): ?><p class="page-sub"><?= e($page['subtitle']) ?></p><?php endif; ?>
      </div>
      <div class="page-meta">
        <span class="clock" title="<?= e(APP_TIMEZONE) ?>">
          <?= icon('clock', 16) ?>
          <time datetime="<?= e($now->format(DATE_ATOM)) ?>" data-clock data-tz="<?= e(APP_TIMEZONE) ?>"><?= e($now->format('D, M j · H:i')) ?></time>
        </span>
        <a class="user-chip" href="settings.php" title="Account settings">
          <span class="avatar avatar-sm"><?= e(initials($user['name'])) ?></span>
          <span class="user-chip-text">
            <strong><?= e($user['name']) ?></strong>
            <span><?= e($user['student_id']) ?></span>
          </span>
        </a>
      </div>
    </header>

    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>">
        <?= icon($f['type'] === 'error' ? 'alert' : ($f['type'] === 'success' ? 'check' : 'info')) ?>
        <span><?= e($f['message']) ?></span>
        <button type="button" class="alert-close" aria-label="Dismiss" data-dismiss><?= icon('x', 16) ?></button>
      </div>
    <?php endforeach; ?>
