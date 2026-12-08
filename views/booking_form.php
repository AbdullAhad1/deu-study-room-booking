<?php
/**
 * Booking form shared by the dashboard and the Book Room page.
 * Expects: $form = ['room' => array, 'date' => ..., 'start' => ..., 'end' => ..., 'back' => ..., 'minutes_left' => int]
 */
$slots = time_slots();
$startOptions = array_slice($slots, 0, -1);
$endOptions = array_slice($slots, 1);
$maxDate = now_dt()->modify('+' . ADVANCE_DAYS . ' days')->format('Y-m-d');
$room = $form['room'];
?>
<form method="post" action="booking_action.php" class="stack booking-form" data-booking-form data-capacity="<?= (int) $room['capacity'] ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="create">
  <input type="hidden" name="room_id" value="<?= (int) $room['id'] ?>">
  <input type="hidden" name="back" value="<?= e($form['back']) ?>">

  <label class="field">
    <span class="field-label">Date</span>
    <input type="date" name="date" value="<?= e(old('date', $form['date'])) ?>" min="<?= e(today()) ?>" max="<?= e($maxDate) ?>" required>
  </label>

  <div class="field-row">
    <label class="field">
      <span class="field-label">Start</span>
      <?= time_select('start', old('start', $form['start']), $startOptions, 'required data-start') ?>
    </label>
    <label class="field">
      <span class="field-label">End</span>
      <?= time_select('end', old('end', $form['end']), $endOptions, 'required data-end') ?>
    </label>
  </div>
  <p class="field-hint" data-duration></p>

  <label class="field">
    <span class="field-label">Purpose</span>
    <input type="text" name="purpose" value="<?= e(old('purpose', $form['purpose'] ?? '')) ?>" maxlength="100" placeholder="e.g. SE group study" required>
  </label>

  <label class="field">
    <span class="field-label">Participants <span class="field-optional">optional</span></span>
    <textarea name="participants" rows="2" placeholder="Student IDs, separated by commas" data-participants><?= e(old('participants')) ?></textarea>
    <span class="field-hint" data-headcount>You + 0 others · <?= (int) $room['capacity'] ?> seats</span>
  </label>

  <label class="check">
    <input type="checkbox" name="agree" value="1" required>
    <span>I agree to the <a href="notices.php?cat=guideline" target="_blank" rel="noopener">study room rules</a>, including the <?= CHECKIN_GRACE_MINUTES ?>-minute check-in policy.</span>
  </label>

  <button type="submit" class="btn btn-primary btn-block">Book Room <?= e($room['code']) ?></button>
  <p class="field-hint center">
    <?= $form['minutes_left'] > 0
        ? e(fmt_duration($form['minutes_left'])) . ' of your ' . e(fmt_duration(MAX_DAILY_MINUTES)) . ' daily limit left · ' . e(day_label($form['date']))
        : 'Daily limit reached · ' . e(day_label($form['date'])) ?>
  </p>
</form>
