<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$pdo = db();

$floor = (int) ($_GET['floor'] ?? $user['default_floor']);
if (!in_array($floor, FLOORS, true)) {
    $floor = FLOORS[0];
}

$rooms = rooms_live_status($pdo);

$stats = ['empty' => 0, 'later' => 0, 'in_use' => 0, 'people' => 0];
$freeByFloor = array_fill_keys(FLOORS, 0);
foreach ($rooms as $r) {
    match ($r['live']) {
        'empty'              => $stats['empty']++,
        'later'              => $stats['later']++,
        'in_use', 'awaiting' => $stats['in_use']++,
    };
    $stats['people'] += $r['occupants'];
    if (in_array($r['live'], ['empty', 'later'], true)) {
        $freeByFloor[(int) $r['floor']]++;
    }
}

$floorRooms = array_values(array_filter($rooms, static fn($r) => (int) $r['floor'] === $floor));

$selected = null;
$selectedId = (int) ($_GET['room'] ?? 0);
foreach ($floorRooms as $r) {
    if ((int) $r['id'] === $selectedId) {
        $selected = $r;
    }
}

$window = default_window();
$todayRows = $selected ? (day_bookings($pdo, [$selected['id']], today())[(int) $selected['id']] ?? []) : [];

$next = next_user_booking($pdo, (int) $user['id']);
$notices = $pdo->query('SELECT id, category, title, published_at FROM notices ORDER BY is_pinned DESC, published_at DESC LIMIT 4')->fetchAll();
$suspendedUntil = user_suspended_until($pdo, (int) $user['id']);

$page = ['title' => 'Dashboard', 'subtitle' => 'Live availability across ' . BUILDING_NAME . ' study rooms', 'active' => 'home'];
require __DIR__ . '/views/layout_top.php';
?>

<?php if ($suspendedUntil): ?>
  <div class="alert alert-error"><?= icon('lock') ?><span>Your booking privileges are suspended until <strong><?= e($suspendedUntil->format('M j, H:i')) ?></strong> due to repeated no-shows.</span></div>
<?php endif; ?>

<section class="stats" aria-label="Right now, all floors">
  <div class="stat">
    <span class="stat-icon tone-green"><?= icon('door') ?></span>
    <div><span class="stat-label">Empty</span><strong class="stat-value"><?= $stats['empty'] ?></strong></div>
  </div>
  <div class="stat">
    <span class="stat-icon tone-amber"><?= icon('calendar') ?></span>
    <div><span class="stat-label">Booked later</span><strong class="stat-value"><?= $stats['later'] ?></strong></div>
  </div>
  <div class="stat">
    <span class="stat-icon tone-red"><?= icon('activity') ?></span>
    <div><span class="stat-label">In use</span><strong class="stat-value"><?= $stats['in_use'] ?></strong></div>
  </div>
  <div class="stat">
    <span class="stat-icon tone-blue"><?= icon('users') ?></span>
    <div><span class="stat-label">People inside</span><strong class="stat-value"><?= $stats['people'] ?></strong></div>
  </div>
</section>

<section class="dash-grid">
  <div class="card building-card">
    <div class="card-head"><h2>Floors</h2></div>
    <?= building_elevation($floor, $freeByFloor) ?>
  </div>

  <div class="card plan-card">
    <div class="card-head">
      <h2>Floor <?= $floor ?></h2>
      <div class="floor-tabs" role="tablist" aria-label="Floor">
        <?php foreach (FLOORS as $f): ?>
          <a role="tab" href="<?= e(url('index.php', ['floor' => $f])) ?>" class="floor-tab<?= $f === $floor ? ' is-active' : '' ?>" aria-selected="<?= $f === $floor ? 'true' : 'false' ?>"><?= $f ?>F</a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if ($floorRooms): ?>
      <?= floor_plan($floor, $floorRooms, $selected ? (int) $selected['id'] : null) ?>
    <?php else: ?>
      <div class="empty">No study rooms on this floor.</div>
    <?php endif; ?>
    <ul class="legend">
      <li><span class="dot dot-green"></span>Available</li>
      <li><span class="dot dot-amber"></span>Booked later today</li>
      <li><span class="dot dot-red"></span>In use / reserved now</li>
      <li class="legend-hint">Select a room to book it</li>
    </ul>
  </div>

  <div class="card quick-card" id="quick-book">
    <div class="card-head"><h2>Room booking</h2></div>
    <?php if ($selected): ?>
      <?php [$label, $tone] = live_meta($selected['live']); ?>
      <div class="selected-room">
        <div>
          <strong class="selected-code">Room <?= e($selected['code']) ?></strong>
          <span class="muted small"><?= (int) $selected['floor'] ?>F · <?= e($selected['wing']) ?></span>
        </div>
        <?= badge($label, $tone) ?>
      </div>
      <?= equipment_list($selected) ?>
      <div class="mini-timeline">
        <span class="field-label">Today</span>
        <?= timeline($todayRows, (int) $user['id'], null, true) ?>
      </div>
      <?php
        $form = [
            'room' => $selected,
            'date' => $window['date'],
            'start' => $window['start'],
            'end' => $window['end'],
            'back' => url('index.php', ['floor' => $floor, 'room' => $selected['id']]),
            'minutes_left' => max(0, MAX_DAILY_MINUTES - user_booked_minutes($pdo, (int) $user['id'], $window['date'])),
        ];
        require __DIR__ . '/views/booking_form.php';
      ?>
    <?php else: ?>
      <div class="empty empty-tall">
        <?= icon('pin', 28) ?>
        <p><strong>Pick a room on the floor plan</strong></p>
        <p class="muted small">Or search by time and group size on <a href="book.php">Book Room</a>.</p>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="dash-bottom">
  <div class="card">
    <div class="card-head">
      <h2>Your next booking</h2>
      <a class="link-quiet" href="bookings.php">All bookings <?= icon('chevron', 14) ?></a>
    </div>
    <?php if ($next): ?>
      <?php [, $stateLabel, $stateTone] = booking_state($next); ?>
      <div class="next-booking">
        <div class="next-when">
          <strong><?= e(day_label($next['booking_date'])) ?></strong>
          <span><?= e(short_time($next['start_time'])) ?>–<?= e(short_time($next['end_time'])) ?></span>
        </div>
        <div class="next-what">
          <strong>Room <?= e($next['code']) ?></strong>
          <span class="muted"><?= (int) $next['floor'] ?>F <?= e($next['wing']) ?> · <?= e($next['purpose']) ?></span>
        </div>
        <?= badge($stateLabel, $stateTone) ?>
      </div>
    <?php else: ?>
      <p class="muted">You have no upcoming bookings. <a href="book.php">Find a room</a></p>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head">
      <h2>Notices</h2>
      <a class="link-quiet" href="notices.php">View all <?= icon('chevron', 14) ?></a>
    </div>
    <ul class="notice-mini">
      <?php foreach ($notices as $n): ?>
        <li>
          <a href="notices.php#notice-<?= (int) $n['id'] ?>"><?= e($n['title']) ?></a>
          <time class="muted small"><?= e((new DateTimeImmutable($n['published_at']))->format('M j')) ?></time>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>

<?php require __DIR__ . '/views/layout_bottom.php'; ?>
