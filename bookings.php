<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$pdo = db();
$uid = (int) $user['id'];

$tab = (string) ($_GET['tab'] ?? 'upcoming');
if (!in_array($tab, ['upcoming', 'past', 'cancelled'], true)) {
    $tab = 'upcoming';
}

$counts = user_booking_counts($pdo, $uid);
$rows = user_bookings($pdo, $uid, $tab);
$noShows = user_noshow_count($pdo, $uid);
$suspendedUntil = user_suspended_until($pdo, $uid);
$back = url('bookings.php', ['tab' => $tab]);
$slots = time_slots();

$tabs = [
    'upcoming'  => 'Upcoming',
    'past'      => 'Past history',
    'cancelled' => 'Cancelled',
];

$page = ['title' => 'My Bookings', 'subtitle' => 'Check in, extend, or manage your reservations', 'active' => 'bookings'];
require __DIR__ . '/views/layout_top.php';
?>

<?php if ($suspendedUntil): ?>
  <div class="alert alert-error"><?= icon('lock') ?><span>Booking is suspended until <strong><?= e($suspendedUntil->format('M j, H:i')) ?></strong> after <?= NOSHOW_LIMIT ?> no-shows. Existing check-ins are unaffected.</span></div>
<?php elseif ($noShows > 0): ?>
  <div class="alert alert-warning"><?= icon('alert') ?><span>You have <strong><?= $noShows ?> of <?= NOSHOW_LIMIT ?></strong> no-shows in the last <?= NOSHOW_WINDOW_DAYS ?> days. Reaching <?= NOSHOW_LIMIT ?> suspends booking for <?= SUSPENSION_DAYS ?> days.</span></div>
<?php endif; ?>

<div class="card">
  <nav class="tabs" aria-label="Booking lists">
    <?php foreach ($tabs as $key => $label): ?>
      <a href="<?= e(url('bookings.php', ['tab' => $key])) ?>" class="tab<?= $tab === $key ? ' is-active' : '' ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>>
        <?= e($label) ?> <span class="tab-count"><?= $counts[$key] ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <?php if (!$rows): ?>
    <div class="empty empty-tall">
      <?= icon('calendar', 28) ?>
      <p><strong><?= $tab === 'upcoming' ? 'No upcoming bookings' : ($tab === 'past' ? 'No past bookings yet' : 'Nothing cancelled') ?></strong></p>
      <?php if ($tab === 'upcoming'): ?><p><a class="btn btn-primary btn-sm" href="book.php">Book a room</a></p><?php endif; ?>
    </div>
  <?php else: ?>
    <ul class="booking-list">
      <?php foreach ($rows as $b): ?>
        <?php
          [$state, $label, $tone] = booking_state($b);
          $startsAt = new DateTimeImmutable($b['booking_date'] . ' ' . $b['start_time']);
          [$checkinOpens] = checkin_window($b);
          $startMin = minutes_of($b['start_time']);
        ?>
        <li class="booking-row">
          <div class="booking-thumb"><?= room_thumb($b) ?></div>

          <div class="booking-main">
            <p class="booking-when">
              <strong><?= e(day_label($b['booking_date'])) ?></strong>
              <span><?= e(short_time($b['start_time'])) ?>–<?= e(short_time($b['end_time'])) ?></span>
              <span class="muted">· <?= e(fmt_duration(minutes_of($b['end_time']) - $startMin)) ?></span>
            </p>
            <p class="booking-room">Room <?= e($b['code']) ?></p>
            <p class="booking-meta muted small">
              <span><?= icon('pin', 14) ?><?= (int) $b['floor'] ?>F <?= e($b['wing']) ?></span>
              <span><?= icon('users', 14) ?><?= (int) $b['headcount'] ?> <?= (int) $b['headcount'] === 1 ? 'person' : 'people' ?></span>
              <span><?= icon('pen', 14) ?><?= e($b['purpose']) ?></span>
            </p>
            <?php if ($state === 'cancelled' && !empty($b['cancelled_by'])): ?>
              <p class="small muted">Cancelled by the study room office. Contact <?= e(HELPDESK_EMAIL) ?> with questions.</p>
            <?php elseif ($state === 'upcoming' && $startsAt->format('Y-m-d') === today()): ?>
              <p class="small muted">Check-in opens at <?= e($checkinOpens->format('H:i')) ?></p>
            <?php elseif ($state === 'checkin'): ?>
              <p class="small text-blue">Check in by <?= e($startsAt->modify('+' . CHECKIN_GRACE_MINUTES . ' minutes')->format('H:i')) ?> or the room is released.</p>
            <?php endif; ?>
          </div>

          <div class="booking-side">
            <?= badge($label, $tone) ?>
            <div class="booking-actions">
              <?php if ($state === 'in_use'): ?>
                <form method="post" action="booking_action.php">
                  <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                  <button class="btn btn-sm btn-secondary" name="action" value="extend">+<?= EXTEND_MINUTES ?> min</button>
                  <button class="btn btn-sm btn-primary" name="action" value="checkout" data-confirm="Check out now and release the room?">Check out</button>
                </form>

              <?php elseif ($state === 'checkin'): ?>
                <form method="post" action="booking_action.php">
                  <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                  <?php if ($startsAt > now_dt()): ?>
                    <button class="btn btn-sm btn-ghost-danger" name="action" value="cancel" data-confirm="Cancel this booking?">Cancel</button>
                  <?php endif; ?>
                  <button class="btn btn-sm btn-primary" name="action" value="checkin">Check in</button>
                </form>

              <?php elseif ($state === 'upcoming'): ?>
                <details class="popover">
                  <summary class="btn btn-sm btn-secondary">Edit time</summary>
                  <form method="post" action="booking_action.php" class="popover-body stack">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reschedule">
                    <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                    <input type="hidden" name="back" value="<?= e($back) ?>">
                    <div class="field-row">
                      <label class="field"><span class="field-label">Start</span><?= time_select('start', short_time($b['start_time']), array_slice($slots, 0, -1), 'data-start') ?></label>
                      <label class="field"><span class="field-label">End</span><?= time_select('end', short_time($b['end_time']), array_slice($slots, 1), 'data-end') ?></label>
                    </div>
                    <button class="btn btn-sm btn-primary btn-block">Save</button>
                  </form>
                </details>
                <form method="post" action="booking_action.php">
                  <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                  <button class="btn btn-sm btn-ghost-danger" name="action" value="cancel" data-confirm="Cancel your booking for Room <?= e($b['code']) ?>?">Cancel</button>
                </form>

              <?php elseif ($tab !== 'upcoming'): ?>
                <a class="btn btn-sm btn-secondary" href="<?= e(url('book.php', ['room' => $b['room_id'], 'floor' => $b['floor'], 'start' => short_time($b['start_time']), 'end' => short_time($b['end_time'])])) ?>#confirm">Book again</a>
              <?php endif; ?>
            </div>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/views/layout_bottom.php'; ?>
