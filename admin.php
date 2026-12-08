<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/admin.php';

$user = require_admin();
$pdo = db();

$views = [
    'overview' => ['Overview', 'chart'],
    'bookings' => ['Bookings', 'calendar'],
    'rooms'    => ['Rooms', 'door'],
    'notices'  => ['Notices', 'megaphone'],
    'students' => ['Students', 'users'],
    'activity' => ['Activity log', 'list'],
];
$view = (string) ($_GET['view'] ?? 'overview');
if (!isset($views[$view])) {
    $view = 'overview';
}
$self = static fn(array $p = []): string => url('admin.php', ['view' => $view] + $p);
$back = $_SERVER['QUERY_STRING'] ? 'admin.php?' . $_SERVER['QUERY_STRING'] : 'admin.php';

$statusTone = ['reserved' => 'neutral', 'checked_in' => 'red', 'completed' => 'green', 'no_show' => 'amber', 'cancelled' => 'muted'];
$statusLabel = ['reserved' => 'Reserved', 'checked_in' => 'In use', 'completed' => 'Completed', 'no_show' => 'No-show', 'cancelled' => 'Cancelled'];
$catLabel = ['announcement' => ['Announcement', 'blue'], 'guideline' => ['Guideline', 'green'], 'maintenance' => ['Maintenance', 'amber']];

$page = ['title' => 'Admin', 'subtitle' => 'Manage bookings, rooms, notices and students', 'active' => 'admin'];
require __DIR__ . '/views/layout_top.php';
?>

<nav class="admin-tabs" aria-label="Admin sections">
  <?php foreach ($views as $key => [$label, $ico]): ?>
    <a href="<?= e(url('admin.php', ['view' => $key])) ?>" class="admin-tab<?= $view === $key ? ' is-active' : '' ?>"<?= $view === $key ? ' aria-current="page"' : '' ?>>
      <?= icon($ico, 16) ?><span><?= e($label) ?></span>
    </a>
  <?php endforeach; ?>
</nav>

<?php /* ================================================================ OVERVIEW */ ?>
<?php if ($view === 'overview'): ?>
  <?php
    $o = admin_overview($pdo);
    $live = rooms_live_status($pdo);
    $byFloor = [];
    foreach ($live as $r) $byFloor[(int) $r['floor']][] = $r;
    $log = admin_recent_log($pdo, 8);
    $nowHour = (int) now_dt()->format('G');
    $maxHours = max(1, ...array_map(static fn($r) => (float) $r['hours'], $o['top_rooms'] ?: [['hours' => 1]]));
  ?>
  <section class="stats stats-5">
    <div class="stat"><div><span class="stat-label">Bookings today</span><strong class="stat-value"><?= $o['bookings_today'] ?></strong><span class="stat-note"><?= $o['cancelled_today'] ?> cancelled</span></div></div>
    <div class="stat"><div><span class="stat-label">Utilisation today</span><strong class="stat-value"><?= $o['utilisation'] ?>%</strong><span class="stat-note">of bookable room-hours</span></div></div>
    <div class="stat"><div><span class="stat-label">In use now</span><strong class="stat-value"><?= $o['in_use'] ?><small> / <?= $o['room_count'] ?></small></strong><span class="stat-note"><?= $o['people'] ?> people checked in</span></div></div>
    <div class="stat"><div><span class="stat-label">No-show rate, 7 days</span><strong class="stat-value"><?= $o['noshow_rate'] ?>%</strong><span class="stat-note"><?= $o['noshows_week'] ?> no-shows</span></div></div>
    <div class="stat"><div><span class="stat-label">Suspended students</span><strong class="stat-value"><?= $o['suspended'] ?></strong><span class="stat-note"><a href="admin.php?view=students">Review</a></span></div></div>
  </section>

  <div class="admin-grid">
    <section class="card">
      <div class="card-head"><h2>Occupancy by hour · today</h2><span class="muted small">% of rooms booked</span></div>
      <div class="hour-chart" role="img" aria-label="Hourly room occupancy today">
        <?php foreach ($o['hours'] as $h => $pct): ?>
          <div class="hour-col<?= $h === $nowHour ? ' is-now' : '' ?><?= $h < $nowHour ? ' is-past' : '' ?>" title="<?= sprintf('%02d:00', $h) ?> · <?= $pct ?>%">
            <span class="hour-val"><?= $pct ?></span>
            <span class="hour-bar" style="height: <?= max(2, $pct) ?>%"></span>
            <span class="hour-label"><?= sprintf('%02d', $h) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2>Busiest rooms · 30 days</h2><span class="muted small">hours used</span></div>
      <ul class="bar-list">
        <?php foreach ($o['top_rooms'] as $r): ?>
          <li>
            <span class="bar-name">Room <?= e($r['code']) ?></span>
            <span class="bar-track"><span style="width: <?= round($r['hours'] / $maxHours * 100) ?>%"></span></span>
            <span class="bar-num"><?= e(number_format((float) $r['hours'], 1)) ?>h</span>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section class="card">
      <div class="card-head"><h2>Rooms right now</h2>
        <ul class="legend legend-inline"><li><span class="dot dot-green"></span>Free</li><li><span class="dot dot-amber"></span>Later</li><li><span class="dot dot-red"></span>Busy</li></ul>
      </div>
      <div class="room-matrix">
        <?php foreach (array_reverse(FLOORS) as $f): ?>
          <div class="matrix-row">
            <span class="matrix-floor"><?= $f ?>F</span>
            <?php foreach ($byFloor[$f] ?? [] as $r): [$lbl, $tone] = live_meta($r['live']); ?>
              <a class="matrix-cell tone-<?= e($tone) ?>" href="<?= e(url('index.php', ['floor' => $f, 'room' => $r['id']])) ?>" title="Room <?= e($r['code']) ?> · <?= e($lbl) ?><?= $r['until'] ? ' until ' . e($r['until']) : '' ?>"><?= e($r['code']) ?></a>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2>Recent admin activity</h2><a class="link-quiet" href="admin.php?view=activity">Full log <?= icon('chevron', 14) ?></a></div>
      <?php if (!$log): ?>
        <p class="muted">No admin actions yet.</p>
      <?php else: ?>
        <ul class="activity">
          <?php foreach ($log as $l): ?>
            <li><span><?= e($l['detail']) ?></span><time class="muted small"><?= e((new DateTimeImmutable($l['created_at']))->format('M j, H:i')) ?></time></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>

<?php /* ================================================================ BOOKINGS */ ?>
<?php elseif ($view === 'bookings'): ?>
  <?php
    $f = [
        'date' => is_valid_date((string) ($_GET['date'] ?? '')) ? $_GET['date'] : today(),
        'status' => array_key_exists((string) ($_GET['status'] ?? ''), $statusLabel) ? $_GET['status'] : '',
        'floor' => in_array((int) ($_GET['floor'] ?? 0), FLOORS, true) ? (int) $_GET['floor'] : 0,
        'q' => trim((string) ($_GET['q'] ?? '')),
    ];
    $rows = admin_bookings($pdo, $f);
    $counts = array_count_values(array_column($rows, 'status'));
  ?>
  <form class="card admin-filter" method="get">
    <input type="hidden" name="view" value="bookings">
    <label class="field"><span class="field-label">Date</span><input type="date" name="date" value="<?= e($f['date']) ?>"></label>
    <label class="field"><span class="field-label">Status</span>
      <select name="status"><option value="">All statuses</option>
        <?php foreach ($statusLabel as $k => $l): ?><option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label class="field"><span class="field-label">Floor</span>
      <select name="floor"><option value="">All floors</option>
        <?php foreach (FLOORS as $fl): ?><option value="<?= $fl ?>"<?= $f['floor'] === $fl ? ' selected' : '' ?>><?= $fl ?>F</option><?php endforeach; ?>
      </select>
    </label>
    <label class="field search-field"><span class="field-label">Search</span>
      <span class="search"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Student, ID, room or purpose"></span>
    </label>
    <button class="btn btn-primary">Apply</button>
  </form>

  <section class="card">
    <div class="card-head">
      <h2><?= count($rows) ?> booking<?= count($rows) === 1 ? '' : 's' ?> · <?= e(day_label($f['date'])) ?></h2>
      <div class="count-chips">
        <?php foreach ($statusLabel as $k => $l): if (empty($counts[$k])) continue; ?>
          <?= badge($counts[$k] . ' ' . strtolower($l), $statusTone[$k]) ?>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if (!$rows): ?>
      <div class="empty">No bookings match these filters.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Time</th><th>Room</th><th>Student</th><th>Purpose</th><th class="num">People</th><th>Status</th><th class="actions-col"><span class="sr-only">Actions</span></th></tr></thead>
          <tbody>
            <?php foreach ($rows as $b): ?>
              <tr>
                <td class="nowrap"><strong><?= e(short_time($b['start_time'])) ?>–<?= e(short_time($b['end_time'])) ?></strong></td>
                <td class="nowrap">Room <?= e($b['code']) ?> <span class="muted small"><?= (int) $b['floor'] ?>F</span></td>
                <td><span class="cell-main"><?= e($b['name']) ?></span><span class="cell-sub"><?= e($b['student_id']) ?></span></td>
                <td class="truncate" title="<?= e($b['purpose']) ?>"><?= e($b['purpose']) ?></td>
                <td class="num"><?= (int) $b['headcount'] ?></td>
                <td><?= badge($statusLabel[$b['status']], $statusTone[$b['status']]) ?><?= $b['cancelled_by'] ? '<span class="cell-sub">by staff</span>' : '' ?></td>
                <td class="actions-col">
                  <?php if (in_array($b['status'], ['reserved', 'checked_in'], true)): ?>
                    <details class="popover">
                      <summary class="btn btn-sm btn-ghost-danger">Cancel</summary>
                      <form method="post" action="admin_action.php" class="popover-body stack">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="booking.cancel">
                        <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                        <input type="hidden" name="back" value="<?= e($back) ?>">
                        <label class="field"><span class="field-label">Reason <span class="field-optional">shown in the log</span></span>
                          <input type="text" name="reason" maxlength="80" placeholder="e.g. Room maintenance"></label>
                        <button class="btn btn-sm btn-primary btn-block">Cancel booking</button>
                      </form>
                    </details>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

<?php /* ================================================================ ROOMS */ ?>
<?php elseif ($view === 'rooms'): ?>
  <?php $rooms = admin_rooms($pdo); $free = free_map_slots($pdo); $wings = ['West Wing', 'Central', 'East Wing']; ?>
  <div class="admin-split">
    <section class="card">
      <div class="card-head"><h2><?= count($rooms) ?> rooms</h2><span class="muted small"><?= count(array_filter($rooms, static fn($r) => $r['is_active'])) ?> open for booking</span></div>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Room</th><th>Location</th><th class="num">Seats</th><th>Equipment</th><th class="num">Upcoming</th><th class="num">Used, 30d</th><th>Status</th><th class="actions-col"><span class="sr-only">Actions</span></th></tr></thead>
          <tbody>
            <?php foreach ($rooms as $r): ?>
              <tr class="<?= $r['is_active'] ? '' : 'is-muted' ?>">
                <td class="nowrap"><strong>Room <?= e($r['code']) ?></strong></td>
                <td class="nowrap"><?= (int) $r['floor'] ?>F · <?= e($r['wing']) ?></td>
                <td class="num"><?= (int) $r['capacity'] ?></td>
                <td class="small"><?= e(implode(', ', array_filter([$r['has_projector'] ? 'Projector' : null, $r['has_monitor'] ? 'Monitor' : null, $r['has_whiteboard'] ? 'Whiteboard' : null])) ?: '—') ?></td>
                <td class="num"><?= (int) $r['upcoming'] ?></td>
                <td class="num"><?= (int) $r['used_30d'] ?></td>
                <td><?= $r['is_active'] ? badge('Open', 'green') : badge('Closed', 'muted') ?></td>
                <td class="actions-col">
                  <div class="row-actions">
                    <details class="popover">
                      <summary class="btn btn-sm btn-secondary">Edit</summary>
                      <form method="post" action="admin_action.php" class="popover-body stack">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="room.update">
                        <input type="hidden" name="room_id" value="<?= (int) $r['id'] ?>">
                        <input type="hidden" name="back" value="<?= e($back) ?>">
                        <div class="field-row">
                          <label class="field"><span class="field-label">Seats</span><input type="number" name="capacity" min="1" max="30" value="<?= (int) $r['capacity'] ?>" required></label>
                          <label class="field"><span class="field-label">Wing</span>
                            <select name="wing"><?php foreach ($wings as $w): ?><option<?= $r['wing'] === $w ? ' selected' : '' ?>><?= e($w) ?></option><?php endforeach; ?></select></label>
                        </div>
                        <label class="check"><input type="checkbox" name="has_projector" value="1"<?= $r['has_projector'] ? ' checked' : '' ?>><span>Projector</span></label>
                        <label class="check"><input type="checkbox" name="has_monitor" value="1"<?= $r['has_monitor'] ? ' checked' : '' ?>><span>Monitor</span></label>
                        <label class="check"><input type="checkbox" name="has_whiteboard" value="1"<?= $r['has_whiteboard'] ? ' checked' : '' ?>><span>Whiteboard</span></label>
                        <button class="btn btn-sm btn-primary btn-block">Save room</button>
                      </form>
                    </details>
                    <form method="post" action="admin_action.php">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="room.toggle">
                      <input type="hidden" name="room_id" value="<?= (int) $r['id'] ?>">
                      <input type="hidden" name="back" value="<?= e($back) ?>">
                      <?php if ($r['is_active']): ?>
                        <button class="btn btn-sm btn-ghost-danger" data-confirm="Close Room <?= e($r['code']) ?>? <?= (int) $r['upcoming'] ?> upcoming reservation(s) will be cancelled.">Close</button>
                      <?php else: ?>
                        <button class="btn btn-sm btn-secondary">Reopen</button>
                      <?php endif; ?>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2>Add a room</h2></div>
      <?php if (!$free): ?>
        <p class="muted">Every position on the floor plans is in use. Close a room or extend the floor layout in <code>includes/ui.php</code>.</p>
      <?php else: ?>
        <form method="post" action="admin_action.php" class="stack">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="room.create">
          <input type="hidden" name="back" value="<?= e($back) ?>">
          <label class="field"><span class="field-label">Position on floor plan</span>
            <select name="position" required>
              <?php foreach ($free as [$fl, $slot]): ?><option value="<?= $fl ?>-<?= $slot ?>"><?= $fl ?>F · slot <?= $slot ?> (Room <?= sprintf('%d%02d', $fl, $slot) ?>)</option><?php endforeach; ?>
            </select>
          </label>
          <div class="field-row">
            <label class="field"><span class="field-label">Seats</span><input type="number" name="capacity" min="1" max="30" value="4" required></label>
            <label class="field"><span class="field-label">Wing</span><select name="wing"><?php foreach ($wings as $w): ?><option><?= e($w) ?></option><?php endforeach; ?></select></label>
          </div>
          <label class="check"><input type="checkbox" name="has_projector" value="1"><span>Projector</span></label>
          <label class="check"><input type="checkbox" name="has_monitor" value="1"><span>Monitor</span></label>
          <label class="check"><input type="checkbox" name="has_whiteboard" value="1" checked><span>Whiteboard</span></label>
          <button class="btn btn-primary">Add room</button>
        </form>
      <?php endif; ?>
      <p class="field-hint admin-note">Closing a room hides it from students and cancels its upcoming reservations. Sessions already checked in continue.</p>
    </section>
  </div>

<?php /* ================================================================ NOTICES */ ?>
<?php elseif ($view === 'notices'): ?>
  <?php
    $notices = $pdo->query('SELECT * FROM notices ORDER BY is_pinned DESC, published_at DESC')->fetchAll();
    $editing = null;
    if (!empty($_GET['edit'])) {
        foreach ($notices as $n) if ((int) $n['id'] === (int) $_GET['edit']) $editing = $n;
    }
    $nv = static fn(string $k) => old($k, (string) ($editing[$k] ?? ''));
  ?>
  <div class="admin-split">
    <section class="card">
      <div class="card-head"><h2><?= count($notices) ?> notices</h2><a class="btn btn-sm btn-secondary" href="admin.php?view=notices#notice-form"><?= icon('plus', 15) ?>New notice</a></div>
      <ul class="admin-list">
        <?php foreach ($notices as $n): [$cl, $ct] = $catLabel[$n['category']]; ?>
          <li class="<?= $editing && (int) $editing['id'] === (int) $n['id'] ? 'is-editing' : '' ?>">
            <div class="admin-list-main">
              <div class="notice-tags"><?php if ($n['is_pinned']): ?><span class="pin-tag"><?= icon('pin', 13) ?>Pinned</span><?php endif; ?><?= badge($cl, $ct) ?><time class="muted small"><?= e((new DateTimeImmutable($n['published_at']))->format('M j, Y')) ?></time></div>
              <strong><?= e($n['title']) ?></strong>
              <span class="muted small"><?= e($n['summary']) ?></span>
            </div>
            <div class="row-actions">
              <a class="btn btn-sm btn-secondary" href="<?= e(url('admin.php', ['view' => 'notices', 'edit' => $n['id']])) ?>#notice-form">Edit</a>
              <form method="post" action="admin_action.php">
                <?= csrf_field() ?><input type="hidden" name="notice_id" value="<?= (int) $n['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                <button class="btn btn-sm btn-secondary" name="action" value="notice.pin"><?= $n['is_pinned'] ? 'Unpin' : 'Pin' ?></button>
                <button class="btn btn-sm btn-ghost-danger" name="action" value="notice.delete" data-confirm="Delete “<?= e($n['title']) ?>”? This cannot be undone.">Delete</button>
              </form>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section class="card" id="notice-form">
      <div class="card-head"><h2><?= $editing ? 'Edit notice' : 'New notice' ?></h2><?php if ($editing): ?><a class="link-quiet" href="admin.php?view=notices">Cancel edit</a><?php endif; ?></div>
      <form method="post" action="admin_action.php" class="stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="notice.save">
        <input type="hidden" name="notice_id" value="<?= (int) ($editing['id'] ?? 0) ?>">
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <label class="field"><span class="field-label">Category</span>
          <select name="category" required>
            <?php foreach ($catLabel as $k => [$l]): ?><option value="<?= e($k) ?>"<?= $nv('category') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span class="field-label">Title</span><input type="text" name="title" maxlength="160" value="<?= e($nv('title')) ?>" required></label>
        <label class="field"><span class="field-label">Summary</span><input type="text" name="summary" maxlength="255" value="<?= e($nv('summary')) ?>" placeholder="One line shown in the list" required></label>
        <label class="field"><span class="field-label">Body</span>
          <textarea name="body" rows="9" required><?= e($nv('body')) ?></textarea>
          <span class="field-hint">Separate paragraphs with a blank line. Start lines with “- ” for a bullet list.</span>
        </label>
        <label class="check"><input type="checkbox" name="is_pinned" value="1"<?= ($nv('is_pinned') === '1') ? ' checked' : '' ?>><span>Pin to the top of the list</span></label>
        <button class="btn btn-primary"><?= $editing ? 'Save changes' : 'Publish notice' ?></button>
      </form>
    </section>
  </div>

<?php /* ================================================================ STUDENTS */ ?>
<?php elseif ($view === 'students'): ?>
  <?php $q = trim((string) ($_GET['q'] ?? '')); $students = admin_students($pdo, $q); ?>
  <section class="card">
    <div class="card-head">
      <h2><?= count($students) ?> accounts</h2>
      <form method="get" class="inline-search">
        <input type="hidden" name="view" value="students">
        <span class="search"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, student ID or email" aria-label="Search accounts"></span>
      </form>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Name</th><th>Department</th><th>Contact</th><th class="num">Bookings</th><th class="num">Upcoming</th><th class="num">No-shows, <?= NOSHOW_WINDOW_DAYS ?>d</th><th>Status</th><th class="actions-col"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($students as $s): ?>
            <tr>
              <td><span class="cell-main"><?= e($s['name']) ?></span><span class="cell-sub"><?= e($s['student_id']) ?></span></td>
              <td class="small"><?= e($s['department']) ?></td>
              <td class="small"><?= e($s['email']) ?><?= $s['phone'] ? '<span class="cell-sub">' . e($s['phone']) . '</span>' : '' ?></td>
              <td class="num"><?= (int) $s['total'] ?></td>
              <td class="num"><?= (int) $s['upcoming'] ?></td>
              <td class="num"><?= (int) $s['recent_noshows'] ?: '—' ?></td>
              <td>
                <?php if ($s['role'] === 'admin'): ?><?= badge('Admin', 'blue') ?>
                <?php elseif ($s['suspended_until']): ?><?= badge('Suspended', 'red') ?><span class="cell-sub">until <?= e($s['suspended_until']->format('M j')) ?></span>
                <?php elseif ((int) $s['recent_noshows'] > 0): ?><?= badge('Warning', 'amber') ?>
                <?php else: ?><?= badge('Active', 'green') ?><?php endif; ?>
              </td>
              <td class="actions-col">
                <form method="post" action="admin_action.php" class="row-actions">
                  <?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                  <?php if ($s['role'] === 'student' && (int) $s['recent_noshows'] > 0): ?>
                    <button class="btn btn-sm btn-secondary" name="action" value="user.lift" data-confirm="Clear <?= e($s['name']) ?>'s no-shows<?= $s['suspended_until'] ? ' and lift the suspension' : '' ?>?"><?= $s['suspended_until'] ? 'Lift suspension' : 'Clear no-shows' ?></button>
                  <?php endif; ?>
                  <?php if ((int) $s['id'] !== (int) $user['id']): ?>
                    <button class="btn btn-sm btn-ghost" name="action" value="user.role" data-confirm="<?= $s['role'] === 'admin' ? 'Remove admin access from ' . e($s['name']) . '?' : 'Give ' . e($s['name']) . ' full admin access?' ?>"><?= $s['role'] === 'admin' ? 'Remove admin' : 'Make admin' ?></button>
                  <?php endif; ?>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

<?php /* ================================================================ ACTIVITY */ ?>
<?php else: ?>
  <?php $log = admin_recent_log($pdo, 200); ?>
  <section class="card">
    <div class="card-head"><h2>Activity log</h2><span class="muted small">Last <?= count($log) ?> admin actions</span></div>
    <?php if (!$log): ?>
      <div class="empty">Nothing logged yet. Every admin action appears here.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Detail</th></tr></thead>
          <tbody>
            <?php foreach ($log as $l): ?>
              <tr>
                <td class="nowrap"><?= e((new DateTimeImmutable($l['created_at']))->format('M j, H:i')) ?></td>
                <td class="nowrap"><?= e($l['name']) ?></td>
                <td><code><?= e($l['action']) ?></code></td>
                <td><?= e($l['detail']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/views/layout_bottom.php'; ?>
