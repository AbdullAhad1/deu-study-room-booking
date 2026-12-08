<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$pdo = db();
$meId = (int) $user['id'];

/* ---------- Read & sanitise filters ---------- */
$def = default_window();
$slots = time_slots();
$maxDate = now_dt()->modify('+' . ADVANCE_DAYS . ' days')->format('Y-m-d');

$date  = (string) ($_GET['date'] ?? $def['date']);
$start = (string) ($_GET['start'] ?? $def['start']);
$end   = (string) ($_GET['end'] ?? $def['end']);
$cap   = (string) ($_GET['cap'] ?? 'any');
$floor = (int) ($_GET['floor'] ?? 0);

if (!is_valid_date($date)) $date = $def['date'];
if (!in_array($start, $slots, true)) $start = $def['start'];
if (!in_array($end, $slots, true)) $end = $def['end'];
if (!in_array($cap, ['any', 'small', 'medium', 'large'], true)) $cap = 'any';
if (!in_array($floor, FLOORS, true)) $floor = 0;

$windowError = null;
try {
    assert_valid_window($date, $start, $end);
} catch (BookingError $e) {
    $windowError = $e->getMessage();
}

$capRanges = [
    'any'    => ['Any', 1, 99],
    'small'  => ['1–4', 1, 4],
    'medium' => ['5–8', 5, 8],
    'large'  => ['9+', 9, 99],
];
[, $capMin, $capMax] = $capRanges[$cap];

/* ---------- Rooms + availability for the window ---------- */
$rooms = array_values(array_filter(all_rooms($pdo), static function ($r) use ($floor, $capMin, $capMax) {
    return ($floor === 0 || (int) $r['floor'] === $floor)
        && (int) $r['capacity'] >= $capMin && (int) $r['capacity'] <= $capMax;
}));

$byRoom = day_bookings($pdo, array_column($rooms, 'id'), $date);
$s = minutes_of($start);
$e = minutes_of($end);

foreach ($rooms as &$room) {
    $room['rows'] = $byRoom[(int) $room['id']] ?? [];
    $room['clash'] = null;
    foreach ($room['rows'] as $row) {
        if ($row['status'] === 'completed') continue;
        if (minutes_of($row['start_time']) < $e && minutes_of($row['end_time']) > $s) {
            $room['clash'] = $row;
            break;
        }
    }
    $room['available'] = $windowError === null && $room['clash'] === null;
}
unset($room);

usort($rooms, static fn($a, $b) => [$b['available'], $a['floor'], $a['map_slot']] <=> [$a['available'], $b['floor'], $b['map_slot']]);
$availableCount = count(array_filter($rooms, static fn($r) => $r['available']));

/* ---------- Selected room ---------- */
$selected = null;
if (!empty($_GET['room'])) {
    foreach ($rooms as $r) {
        if ((int) $r['id'] === (int) $_GET['room']) $selected = $r;
    }
    $selected ??= find_room($pdo, (int) $_GET['room']);
}

$filters = ['date' => $date, 'start' => $start, 'end' => $end, 'cap' => $cap, 'floor' => $floor ?: null];
$minutesLeft = max(0, MAX_DAILY_MINUTES - user_booked_minutes($pdo, $meId, $date));

$page = ['title' => 'Book Room', 'subtitle' => 'Search by time and group size, then confirm your reservation', 'active' => 'book'];
require __DIR__ . '/views/layout_top.php';
?>

<form class="card filter-bar" method="get" action="book.php" data-filter-form>
  <label class="field">
    <span class="field-label">Date</span>
    <input type="date" name="date" value="<?= e($date) ?>" min="<?= e(today()) ?>" max="<?= e($maxDate) ?>">
  </label>
  <div class="field">
    <span class="field-label">Time</span>
    <div class="time-range">
      <?= time_select('start', $start, array_slice($slots, 0, -1), 'aria-label="Start time" data-start') ?>
      <span aria-hidden="true">–</span>
      <?= time_select('end', $end, array_slice($slots, 1), 'aria-label="End time" data-end') ?>
    </div>
  </div>
  <div class="field" role="group" aria-labelledby="cap-label">
    <span class="field-label" id="cap-label">Group size</span>
    <div class="chips">
      <?php foreach ($capRanges as $key => [$label]): ?>
        <label class="chip">
          <input type="radio" name="cap" value="<?= e($key) ?>"<?= $cap === $key ? ' checked' : '' ?>>
          <span><?= e($label) ?></span>
        </label>
      <?php endforeach; ?>
    </div>
  </div>
  <label class="field">
    <span class="field-label">Floor</span>
    <select name="floor">
      <option value="">All floors</option>
      <?php foreach (FLOORS as $f): ?>
        <option value="<?= $f ?>"<?= $floor === $f ? ' selected' : '' ?>><?= $f ?>F</option>
      <?php endforeach; ?>
    </select>
  </label>
  <button type="submit" class="btn btn-primary"><?= icon('search', 16) ?>Search</button>
</form>

<div class="book-layout">
  <section>
    <div class="results-head">
      <?php if ($windowError): ?>
        <p class="text-error"><?= icon('alert', 16) ?> <?= e($windowError) ?></p>
      <?php else: ?>
        <p><strong><?= $availableCount ?></strong> of <?= count($rooms) ?> rooms free · <?= e(day_label($date)) ?>, <?= e($start) ?>–<?= e($end) ?></p>
      <?php endif; ?>
      <ul class="legend legend-inline">
        <li><span class="sw sw-taken"></span>Booked</li>
        <li><span class="sw sw-mine"></span>Yours</li>
        <li><span class="sw sw-window"></span>Your search</li>
      </ul>
    </div>

    <?php if (!$rooms): ?>
      <div class="card empty">No rooms match those filters. Try a different group size or floor.</div>
    <?php endif; ?>

    <div class="room-grid">
      <?php foreach ($rooms as $r): ?>
        <?php $isSel = $selected && (int) $selected['id'] === (int) $r['id']; ?>
        <article data-floor="<?= (int) $r['floor'] ?>" data-capacity="<?= (int) $r['capacity'] ?>" data-room="<?= (int) $r['id'] ?>" class="room-card<?= $isSel ? ' is-selected' : '' ?><?= $r['available'] ? '' : ' is-unavailable' ?>">
          <div class="room-card-media"><?= room_thumb($r) ?></div>
          <div class="room-card-body">
            <div class="room-card-title">
              <h3>Room <?= e($r['code']) ?></h3>
              <?php if ($r['available']): ?>
                <?= badge('Available', 'green') ?>
              <?php elseif ($r['clash']): ?>
                <?= badge((int) $r['clash']['user_id'] === $meId ? 'Your booking' : 'Booked', (int) $r['clash']['user_id'] === $meId ? 'blue' : 'red') ?>
              <?php else: ?>
                <?= badge('—', 'muted') ?>
              <?php endif; ?>
            </div>
            <p class="muted small"><?= (int) $r['floor'] ?>F · <?= e($r['wing']) ?></p>
            <?= equipment_list($r) ?>
            <?= timeline($r['rows'], $meId, ['start' => $start, 'end' => $end, 'ok' => $r['available']], $date === today()) ?>
            <div class="room-card-foot">
              <?php if ($r['clash']): ?>
                <span class="muted small">Taken <?= e(short_time($r['clash']['start_time'])) ?>–<?= e(short_time($r['clash']['end_time'])) ?></span>
              <?php else: ?>
                <span></span>
              <?php endif; ?>
              <?php if ($r['available']): ?>
                <a class="btn btn-sm <?= $isSel ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e(url('book.php', $filters + ['room' => $r['id']])) ?>#confirm"><?= $isSel ? 'Selected' : 'Select' ?></a>
              <?php else: ?>
                <button class="btn btn-sm btn-secondary" disabled>Unavailable</button>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <aside class="card confirm-card" id="confirm">
    <div class="card-head"><h2>Confirm booking</h2></div>
    <?php if ($selected): ?>
      <div class="selected-room">
        <div>
          <strong class="selected-code">Room <?= e($selected['code']) ?></strong>
          <span class="muted small"><?= (int) $selected['floor'] ?>F · <?= e($selected['wing']) ?> · <?= (int) $selected['capacity'] ?> seats</span>
        </div>
      </div>
      <?php if (empty($selected['available']) && !$windowError): ?>
        <p class="inline-warning"><?= icon('alert', 15) ?>Not free for <?= e($start) ?>–<?= e($end) ?>. Choose another time below.</p>
      <?php endif; ?>
      <?php
        $form = [
            'room' => $selected,
            'date' => $date,
            'start' => $start,
            'end' => $end,
            'back' => url('book.php', $filters + ['room' => $selected['id']]),
            'minutes_left' => $minutesLeft,
        ];
        require __DIR__ . '/views/booking_form.php';
      ?>
    <?php else: ?>
      <div class="empty empty-tall">
        <?= icon('door', 28) ?>
        <p><strong>No room selected</strong></p>
        <p class="muted small">Choose an available room from the list to fill in the details.</p>
      </div>
      <dl class="rules-mini">
        <div><dt>Hours</dt><dd><?= e(OPEN_TIME) ?>–<?= e(CLOSE_TIME) ?></dd></div>
        <div><dt>Per booking</dt><dd>up to <?= e(fmt_duration(MAX_BOOKING_MINUTES)) ?></dd></div>
        <div><dt>Per day</dt><dd>up to <?= e(fmt_duration(MAX_DAILY_MINUTES)) ?></dd></div>
        <div><dt>Book ahead</dt><dd><?= ADVANCE_DAYS ?> days</dd></div>
      </dl>
    <?php endif; ?>
  </aside>
</div>

<?php require __DIR__ . '/views/layout_bottom.php'; ?>
