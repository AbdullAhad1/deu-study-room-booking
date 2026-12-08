<?php
/**
 * Booking domain logic: state transitions, validation and queries.
 *
 * Booking lifecycle:
 *   reserved  -> checked_in -> completed
 *   reserved  -> cancelled            (by the student, before start)
 *   reserved  -> no_show              (not checked in within the grace period)
 *
 * Only `reserved` and `checked_in` bookings hold a room.
 */
declare(strict_types=1);

const ACTIVE_STATUSES = "'reserved','checked_in'";

final class BookingError extends RuntimeException {}

/**
 * Lazily moves bookings forward in time. Runs on every request, so no cron
 * job is needed: expired reservations become no-shows and finished sessions
 * become completed.
 */
function sync_booking_states(PDO $pdo): void
{
    $now = now_dt()->format('Y-m-d H:i:s');

    $pdo->prepare(
        "UPDATE bookings SET status = 'no_show'
          WHERE status = 'reserved'
            AND TIMESTAMP(booking_date, start_time) + INTERVAL " . (int) CHECKIN_GRACE_MINUTES . " MINUTE < ?"
    )->execute([$now]);

    $pdo->prepare(
        "UPDATE bookings SET status = 'completed', checked_out_at = TIMESTAMP(booking_date, end_time)
          WHERE status = 'checked_in'
            AND TIMESTAMP(booking_date, end_time) <= ?"
    )->execute([$now]);
}

/* ======================================================================
 * Queries
 * ==================================================================== */

function all_rooms(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM rooms WHERE is_active = 1 ORDER BY floor, map_slot')->fetchAll();
}

function find_room(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ? AND is_active = 1');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/**
 * Bookings for the given rooms on one day, grouped by room id.
 * Includes completed sessions so the timeline shows real usage.
 */
function day_bookings(PDO $pdo, array $roomIds, string $date): array
{
    if (!$roomIds) {
        return [];
    }
    $in = implode(',', array_fill(0, count($roomIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT id, room_id, user_id, start_time, end_time, status, checked_out_at
           FROM bookings
          WHERE booking_date = ? AND room_id IN ($in)
            AND status IN ('reserved','checked_in','completed')
          ORDER BY start_time"
    );
    $stmt->execute(array_merge([$date], array_map('intval', $roomIds)));

    $grouped = [];
    foreach ($stmt->fetchAll() as $row) {
        $grouped[(int) $row['room_id']][] = $row;
    }
    return $grouped;
}

/**
 * Every active room with its live state right now.
 *   live:   'in_use' | 'awaiting' | 'later' | 'empty'
 */
function rooms_live_status(PDO $pdo): array
{
    $now = now_dt();
    $time = $now->format('H:i:s');

    $stmt = $pdo->prepare(
        "SELECT room_id, start_time, end_time, status, headcount
           FROM bookings
          WHERE booking_date = ? AND status IN (" . ACTIVE_STATUSES . ") AND end_time > ?
          ORDER BY start_time"
    );
    $stmt->execute([$now->format('Y-m-d'), $time]);

    $current = [];
    $next = [];
    foreach ($stmt->fetchAll() as $b) {
        $rid = (int) $b['room_id'];
        if ($b['start_time'] <= $time) {
            $current[$rid] = $b;
        } elseif (!isset($next[$rid])) {
            $next[$rid] = $b;
        }
    }

    $rooms = [];
    foreach (all_rooms($pdo) as $room) {
        $rid = (int) $room['id'];
        $room['live'] = 'empty';
        $room['occupants'] = 0;
        $room['until'] = null;
        $room['next_start'] = isset($next[$rid]) ? short_time($next[$rid]['start_time']) : null;

        if (isset($current[$rid])) {
            $c = $current[$rid];
            $room['live'] = $c['status'] === 'checked_in' ? 'in_use' : 'awaiting';
            $room['occupants'] = $c['status'] === 'checked_in' ? (int) $c['headcount'] : 0;
            $room['until'] = short_time($c['end_time']);
        } elseif (isset($next[$rid])) {
            $room['live'] = 'later';
        }
        $rooms[] = $room;
    }
    return $rooms;
}

function user_bookings(PDO $pdo, int $userId, string $tab): array
{
    [$where, $order] = match ($tab) {
        'past'      => ["b.status IN ('completed','no_show')", 'b.booking_date DESC, b.start_time DESC'],
        'cancelled' => ["b.status = 'cancelled'", 'b.cancelled_at DESC'],
        default     => ['b.status IN (' . ACTIVE_STATUSES . ')', 'b.booking_date, b.start_time'],
    };
    $stmt = $pdo->prepare(
        "SELECT b.*, r.code, r.floor, r.wing, r.capacity, r.has_projector, r.has_monitor
           FROM bookings b JOIN rooms r ON r.id = b.room_id
          WHERE b.user_id = ? AND $where
          ORDER BY $order
          LIMIT 100"
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function user_booking_counts(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        "SELECT
            SUM(status IN ('reserved','checked_in'))  AS upcoming,
            SUM(status IN ('completed','no_show'))   AS past,
            SUM(status = 'cancelled')                AS cancelled
           FROM bookings WHERE user_id = ?"
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return array_map('intval', $row ?: ['upcoming' => 0, 'past' => 0, 'cancelled' => 0]);
}

function next_user_booking(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT b.*, r.code, r.floor, r.wing
           FROM bookings b JOIN rooms r ON r.id = b.room_id
          WHERE b.user_id = ? AND b.status IN (" . ACTIVE_STATUSES . ")
          ORDER BY b.booking_date, b.start_time
          LIMIT 1"
    );
    $stmt->execute([$userId]);
    return $stmt->fetch() ?: null;
}

function find_user_booking(PDO $pdo, int $bookingId, int $userId, bool $lock = false): ?array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM bookings WHERE id = ? AND user_id = ?' . ($lock ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$bookingId, $userId]);
    return $stmt->fetch() ?: null;
}

/** Minutes the student has booked (or used) on a date, excluding cancellations. */
function user_booked_minutes(PDO $pdo, int $userId, string $date, ?int $excludeId = null): int
{
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(end_time, start_time))), 0) / 60
           FROM bookings
          WHERE user_id = ? AND booking_date = ? AND status <> 'cancelled' AND id <> ?"
    );
    $stmt->execute([$userId, $date, $excludeId ?? 0]);
    return (int) $stmt->fetchColumn();
}

function user_noshow_count(PDO $pdo, int $userId): int
{
    $since = now_dt()->modify('-' . NOSHOW_WINDOW_DAYS . ' days')->format('Y-m-d');
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM bookings b JOIN users u ON u.id = b.user_id
          WHERE b.user_id = ? AND b.status = 'no_show' AND b.booking_date >= ?
            AND TIMESTAMP(b.booking_date, b.start_time) > COALESCE(u.noshow_reset_at, '1000-01-01')"
    );
    $stmt->execute([$userId, $since]);
    return (int) $stmt->fetchColumn();
}

/** Returns the end of the student's suspension, or null if they can book. */
function user_suspended_until(PDO $pdo, int $userId): ?DateTimeImmutable
{
    $since = now_dt()->modify('-' . NOSHOW_WINDOW_DAYS . ' days')->format('Y-m-d');
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS n, MAX(TIMESTAMP(b.booking_date, b.start_time)) AS last_at
           FROM bookings b JOIN users u ON u.id = b.user_id
          WHERE b.user_id = ? AND b.status = 'no_show' AND b.booking_date >= ?
            AND TIMESTAMP(b.booking_date, b.start_time) > COALESCE(u.noshow_reset_at, '1000-01-01')"
    );
    $stmt->execute([$userId, $since]);
    $row = $stmt->fetch();

    if ((int) $row['n'] < NOSHOW_LIMIT) {
        return null;
    }
    $until = (new DateTimeImmutable($row['last_at']))->modify('+' . SUSPENSION_DAYS . ' days');
    return $until > now_dt() ? $until : null;
}

/* ======================================================================
 * Validation
 * ==================================================================== */

/** Checks date/time shape and opening hours. Throws BookingError. */
function assert_valid_window(string $date, string $start, string $end, bool $mustBeFuture = true): void
{
    if (!is_valid_date($date)) {
        throw new BookingError('Choose a valid date.');
    }
    $slots = time_slots();
    if (!in_array($start, $slots, true) || !in_array($end, $slots, true)) {
        throw new BookingError('Times must be between ' . OPEN_TIME . ' and ' . CLOSE_TIME . ', in ' . SLOT_MINUTES . '-minute steps.');
    }

    $duration = minutes_of($end) - minutes_of($start);
    if ($duration <= 0) {
        throw new BookingError('End time must be after the start time.');
    }
    if ($duration > MAX_BOOKING_MINUTES) {
        throw new BookingError('A single booking can be at most ' . fmt_duration(MAX_BOOKING_MINUTES) . '.');
    }

    $today = today();
    $lastDay = now_dt()->modify('+' . ADVANCE_DAYS . ' days')->format('Y-m-d');
    if ($date < $today) {
        throw new BookingError('That date has already passed.');
    }
    if ($date > $lastDay) {
        throw new BookingError('Rooms can be booked up to ' . ADVANCE_DAYS . ' days in advance.');
    }

    if ($mustBeFuture) {
        // A slot that started only moments ago is still bookable while check-in is open.
        $startsAt = new DateTimeImmutable("$date $start");
        if ($startsAt->modify('+' . CHECKIN_GRACE_MINUTES . ' minutes') <= now_dt()) {
            throw new BookingError('That start time has already passed. Pick a later slot.');
        }
    }
}

/** @return list<string> normalised student IDs (without the booker). */
function parse_participants(string $raw, string $selfId): array
{
    $tokens = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $ids = [];
    foreach ($tokens as $t) {
        if (!preg_match('/^\d{8,10}$/', $t)) {
            throw new BookingError("“{$t}” is not a valid student ID. Use 8–10 digits, separated by commas.");
        }
        if ($t !== $selfId) {
            $ids[$t] = true;
        }
    }
    // Numeric string keys become ints in PHP arrays, so cast them back.
    return array_map('strval', array_keys($ids));
}

/** Room double-booking and personal overlap checks. Throws BookingError. */
function assert_no_conflicts(PDO $pdo, int $roomId, int $userId, string $date, string $start, string $end, ?int $excludeId = null): void
{
    $params = [$date, "$end:00", "$start:00", $excludeId ?? 0];

    $stmt = $pdo->prepare(
        "SELECT start_time, end_time FROM bookings
          WHERE room_id = ? AND booking_date = ? AND status IN (" . ACTIVE_STATUSES . ")
            AND start_time < ? AND end_time > ? AND id <> ?
          LIMIT 1"
    );
    $stmt->execute(array_merge([$roomId], $params));
    if ($clash = $stmt->fetch()) {
        throw new BookingError(sprintf(
            'This room is already booked from %s to %s.',
            short_time($clash['start_time']),
            short_time($clash['end_time'])
        ));
    }

    $stmt = $pdo->prepare(
        "SELECT r.code, b.start_time, b.end_time FROM bookings b JOIN rooms r ON r.id = b.room_id
          WHERE b.user_id = ? AND b.booking_date = ? AND b.status IN ('reserved','checked_in')
            AND b.start_time < ? AND b.end_time > ? AND b.id <> ?
          LIMIT 1"
    );
    $stmt->execute(array_merge([$userId], $params));
    if ($own = $stmt->fetch()) {
        throw new BookingError(sprintf(
            'You already have Room %s booked from %s to %s.',
            $own['code'],
            short_time($own['start_time']),
            short_time($own['end_time'])
        ));
    }
}

function assert_daily_limit(PDO $pdo, int $userId, string $date, int $minutes, ?int $excludeId = null): void
{
    $used = user_booked_minutes($pdo, $userId, $date, $excludeId);
    if ($used + $minutes > MAX_DAILY_MINUTES) {
        $left = max(0, MAX_DAILY_MINUTES - $used);
        throw new BookingError(sprintf(
            'Daily limit is %s per student. You have %s left on %s.',
            fmt_duration(MAX_DAILY_MINUTES),
            $left ? fmt_duration($left) : 'no time',
            day_label($date)
        ));
    }
}

function assert_not_suspended(PDO $pdo, int $userId): void
{
    if ($until = user_suspended_until($pdo, $userId)) {
        throw new BookingError(sprintf(
            'Booking is suspended until %s because of %d no-shows in the last %d days.',
            $until->format('M j, H:i'),
            NOSHOW_LIMIT,
            NOSHOW_WINDOW_DAYS
        ));
    }
}

/* ======================================================================
 * Commands
 * ==================================================================== */

/** Wraps a unit of work in a transaction, rolling back on any exception. */
function in_transaction(PDO $pdo, callable $work): mixed
{
    $pdo->beginTransaction();
    try {
        $result = $work($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function create_booking(PDO $pdo, array $user, array $in): int
{
    $roomId  = (int) ($in['room_id'] ?? 0);
    $date    = (string) ($in['date'] ?? '');
    $start   = (string) ($in['start'] ?? '');
    $end     = (string) ($in['end'] ?? '');
    $purpose = trim((string) ($in['purpose'] ?? ''));
    $userId  = (int) $user['id'];

    if (empty($in['agree'])) {
        throw new BookingError('Please confirm that you agree to the study room rules.');
    }
    $len = mb_strlen($purpose);
    if ($len < 2 || $len > 100) {
        throw new BookingError('Enter a purpose between 2 and 100 characters.');
    }
    assert_valid_window($date, $start, $end);
    $participants = parse_participants((string) ($in['participants'] ?? ''), (string) $user['student_id']);

    return in_transaction($pdo, function (PDO $pdo) use ($roomId, $userId, $date, $start, $end, $purpose, $participants) {
        // Lock the room and the student so concurrent requests are serialised.
        $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ? AND is_active = 1 FOR UPDATE');
        $stmt->execute([$roomId]);
        $room = $stmt->fetch();
        if (!$room) {
            throw new BookingError('That room is not available for booking.');
        }
        $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$userId]);

        $headcount = 1 + count($participants);
        if ($headcount > (int) $room['capacity']) {
            throw new BookingError(sprintf('Room %s seats %d people; your group has %d.', $room['code'], $room['capacity'], $headcount));
        }

        assert_not_suspended($pdo, $userId);
        assert_daily_limit($pdo, $userId, $date, minutes_of($end) - minutes_of($start));
        assert_no_conflicts($pdo, $roomId, $userId, $date, $start, $end);

        $pdo->prepare(
            'INSERT INTO bookings (room_id, user_id, booking_date, start_time, end_time, purpose, participants, headcount)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $roomId, $userId, $date, "$start:00", "$end:00", $purpose,
            $participants ? implode(', ', $participants) : null, $headcount,
        ]);

        return (int) $pdo->lastInsertId();
    });
}

function cancel_booking(PDO $pdo, int $userId, int $bookingId): void
{
    in_transaction($pdo, function (PDO $pdo) use ($userId, $bookingId) {
        $b = find_user_booking($pdo, $bookingId, $userId, true) ?? throw new BookingError('Booking not found.');
        if ($b['status'] !== 'reserved') {
            throw new BookingError('Only upcoming reservations can be cancelled.');
        }
        if (new DateTimeImmutable($b['booking_date'] . ' ' . $b['start_time']) <= now_dt()) {
            throw new BookingError('This booking has already started. Check in, or it will be released automatically.');
        }
        $pdo->prepare("UPDATE bookings SET status = 'cancelled', cancelled_at = NOW() WHERE id = ?")->execute([$bookingId]);
    });
}

function checkin_booking(PDO $pdo, int $userId, int $bookingId): void
{
    in_transaction($pdo, function (PDO $pdo) use ($userId, $bookingId) {
        $b = find_user_booking($pdo, $bookingId, $userId, true) ?? throw new BookingError('Booking not found.');
        if ($b['status'] !== 'reserved') {
            throw new BookingError('This booking cannot be checked in.');
        }
        [$opens, $closes] = checkin_window($b);
        $now = now_dt();
        if ($now < $opens) {
            throw new BookingError('Check-in opens at ' . $opens->format('H:i') . '.');
        }
        if ($now > $closes) {
            throw new BookingError('The check-in window has closed.');
        }
        $pdo->prepare("UPDATE bookings SET status = 'checked_in', checked_in_at = NOW() WHERE id = ?")->execute([$bookingId]);
    });
}

function checkout_booking(PDO $pdo, int $userId, int $bookingId): void
{
    in_transaction($pdo, function (PDO $pdo) use ($userId, $bookingId) {
        $b = find_user_booking($pdo, $bookingId, $userId, true) ?? throw new BookingError('Booking not found.');
        if ($b['status'] !== 'checked_in') {
            throw new BookingError('You are not checked in to this room.');
        }
        // Shorten the booking to the next slot boundary so the room is released early.
        $now = now_dt();
        $nowMin = (int) $now->format('G') * 60 + (int) $now->format('i');
        $newEnd = max(
            minutes_of($b['start_time']) + SLOT_MINUTES,
            (int) (ceil($nowMin / SLOT_MINUTES) * SLOT_MINUTES)
        );
        $newEnd = min($newEnd, minutes_of($b['end_time']));

        $pdo->prepare("UPDATE bookings SET status = 'completed', checked_out_at = NOW(), end_time = ? WHERE id = ?")
            ->execute([hhmm($newEnd) . ':00', $bookingId]);
    });
}

function extend_booking(PDO $pdo, int $userId, int $bookingId): string
{
    return in_transaction($pdo, function (PDO $pdo) use ($userId, $bookingId) {
        $b = find_user_booking($pdo, $bookingId, $userId, true) ?? throw new BookingError('Booking not found.');
        if (!in_array($b['status'], ['reserved', 'checked_in'], true)) {
            throw new BookingError('Only active bookings can be extended.');
        }
        $pdo->prepare('SELECT id FROM rooms WHERE id = ? FOR UPDATE')->execute([$b['room_id']]);

        $start = short_time($b['start_time']);
        $oldEnd = short_time($b['end_time']);
        $newEnd = hhmm(minutes_of($oldEnd) + EXTEND_MINUTES);

        if (minutes_of($newEnd) > minutes_of(CLOSE_TIME)) {
            throw new BookingError('Rooms close at ' . CLOSE_TIME . '; this booking cannot be extended.');
        }
        if (minutes_of($newEnd) - minutes_of($start) > MAX_BOOKING_MINUTES) {
            throw new BookingError('A single booking can be at most ' . fmt_duration(MAX_BOOKING_MINUTES) . '.');
        }
        assert_daily_limit($pdo, $userId, $b['booking_date'], EXTEND_MINUTES);
        // Only the added slot needs checking.
        assert_no_conflicts($pdo, (int) $b['room_id'], $userId, $b['booking_date'], $oldEnd, $newEnd, (int) $b['id']);

        $pdo->prepare('UPDATE bookings SET end_time = ? WHERE id = ?')->execute(["$newEnd:00", $bookingId]);
        return $newEnd;
    });
}

function reschedule_booking(PDO $pdo, int $userId, int $bookingId, string $start, string $end): void
{
    in_transaction($pdo, function (PDO $pdo) use ($userId, $bookingId, $start, $end) {
        $b = find_user_booking($pdo, $bookingId, $userId, true) ?? throw new BookingError('Booking not found.');
        if ($b['status'] !== 'reserved') {
            throw new BookingError('Only upcoming reservations can be changed.');
        }
        if (new DateTimeImmutable($b['booking_date'] . ' ' . $b['start_time']) <= now_dt()) {
            throw new BookingError('This booking has already started and can no longer be changed.');
        }
        $pdo->prepare('SELECT id FROM rooms WHERE id = ? FOR UPDATE')->execute([$b['room_id']]);

        assert_valid_window($b['booking_date'], $start, $end);
        assert_daily_limit($pdo, $userId, $b['booking_date'], minutes_of($end) - minutes_of($start), (int) $b['id']);
        assert_no_conflicts($pdo, (int) $b['room_id'], $userId, $b['booking_date'], $start, $end, (int) $b['id']);

        $pdo->prepare('UPDATE bookings SET start_time = ?, end_time = ? WHERE id = ?')
            ->execute(["$start:00", "$end:00", $bookingId]);
    });
}

/* ======================================================================
 * Presentation helpers for a booking row
 * ==================================================================== */

/** @return array{0: DateTimeImmutable, 1: DateTimeImmutable} */
function checkin_window(array $b): array
{
    $start = new DateTimeImmutable($b['booking_date'] . ' ' . $b['start_time']);
    return [
        $start->modify('-' . CHECKIN_EARLY_MINUTES . ' minutes'),
        $start->modify('+' . CHECKIN_GRACE_MINUTES . ' minutes'),
    ];
}

/** Display state for a booking: [key, label, tone] */
function booking_state(array $b): array
{
    if ($b['status'] === 'reserved') {
        [$opens, $closes] = checkin_window($b);
        $now = now_dt();
        if ($now >= $opens && $now <= $closes) {
            return ['checkin', 'Check-in open', 'blue'];
        }
        return ['upcoming', 'Upcoming', 'neutral'];
    }
    return match ($b['status']) {
        'checked_in' => ['in_use', 'In use', 'red'],
        'completed'  => ['completed', 'Completed', 'green'],
        'no_show'    => ['no_show', 'No-show', 'amber'],
        'cancelled'  => ['cancelled', 'Cancelled', 'muted'],
        default      => [$b['status'], ucfirst($b['status']), 'neutral'],
    };
}
