<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$pdo = db();

$categories = [
    ''             => 'All',
    'announcement' => 'Announcements',
    'guideline'    => 'Room guidelines',
    'maintenance'  => 'Maintenance',
];

$q = trim((string) ($_GET['q'] ?? ''));
$cat = (string) ($_GET['cat'] ?? '');
if (!array_key_exists($cat, $categories)) {
    $cat = '';
}

$sql = 'SELECT * FROM notices WHERE 1 = 1';
$params = [];
if ($cat !== '') {
    $sql .= ' AND category = ?';
    $params[] = $cat;
}
if ($q !== '') {
    $sql .= ' AND (title LIKE ? OR body LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY is_pinned DESC, published_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$notices = $stmt->fetchAll();

$tone = ['announcement' => 'blue', 'guideline' => 'green', 'maintenance' => 'amber'];
$short = ['announcement' => 'Announcement', 'guideline' => 'Guideline', 'maintenance' => 'Maintenance'];

$page = ['title' => 'Notice & Rules', 'subtitle' => 'Announcements, booking policy and maintenance schedules', 'active' => 'notices'];
require __DIR__ . '/views/layout_top.php';
?>

<div class="card">
  <form method="get" class="notice-filter">
    <label class="search">
      <?= icon('search', 16) ?>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search notices" aria-label="Search notices">
    </label>
    <?php if ($cat !== ''): ?><input type="hidden" name="cat" value="<?= e($cat) ?>"><?php endif; ?>
  </form>
  <div class="chips chips-links">
    <?php foreach ($categories as $key => $label): ?>
      <a class="chip-link<?= $cat === $key ? ' is-active' : '' ?>" href="<?= e(url('notices.php', ['cat' => $key, 'q' => $q])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>

  <?php if (!$notices): ?>
    <div class="empty">No notices match “<?= e($q) ?>”.</div>
  <?php else: ?>
    <div class="notice-list">
      <?php foreach ($notices as $n): ?>
        <details class="notice" id="notice-<?= (int) $n['id'] ?>">
          <summary>
            <div class="notice-head">
              <div class="notice-tags">
                <?php if ($n['is_pinned']): ?><span class="pin-tag"><?= icon('pin', 13) ?>Pinned</span><?php endif; ?>
                <?= badge($short[$n['category']], $tone[$n['category']]) ?>
              </div>
              <h3><?= e($n['title']) ?></h3>
              <p class="muted small"><?= e($n['summary']) ?></p>
            </div>
            <time class="muted small" datetime="<?= e($n['published_at']) ?>"><?= e((new DateTimeImmutable($n['published_at']))->format('M j, Y')) ?></time>
            <?= icon('chevron', 16, 'notice-chevron') ?>
          </summary>
          <div class="notice-body prose">
            <?php foreach (preg_split("/\n\s*\n/", trim($n['body'])) as $para): ?>
              <?php if (preg_match('/^- /m', $para)): ?>
                <ul><?php foreach (preg_split('/\n/', $para) as $li): ?><li><?= e(ltrim($li, '- ')) ?></li><?php endforeach; ?></ul>
              <?php else: ?>
                <p><?= nl2br(e($para)) ?></p>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        </details>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/views/layout_bottom.php'; ?>
