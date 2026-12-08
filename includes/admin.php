<?php
/**
 * Admin-only queries and commands. Every command writes to admin_log.
 */
declare(strict_types=1);

function admin_log(PDO $pdo, int $adminId, string $action, string $detail): void
{
    $pdo->prepare('INSERT INTO admin_log (admin_id, action, detail) VALUES (?, ?, ?)')
        ->execute([$adminId, $action, mb_substr($detail, 0, 255)]);
}

/* ======================================================================
 * Overview
 * ==================================================================== */

function admin_overview(PDO $pdo): array
{
    $today = today();
    $now = now_dt();
    $open = minutes_of(OPEN_TIME);
    $close = minutes_of(CLOSE_TIME);

    $rooms = rooms_live_status($pdo);
    $roomCount = count($rooms);

    $row = $pdo->prepare(
        "SELECT
            COUNT(*)                                                    AS total,
            SUM(status IN ('reserved','checked_in','completed','no_show')) AS kept,
            SUM(status = 'no_show')                                     AS no_shows,
            SUM(status = 'cancelled')                                   AS cancelled,
            COALESCE(SUM(CASE WHEN status IN ('reserved','checked_in','completed')
                THEN TIME_TO_SEC(TIMEDIFF(end_time, start_time)) END), 0) / 60 AS minutes
           FROM bookings WHERE booking_date = ?"
    );
    $row->execute([$today]);
    $day = $row->fetch();

    $week = $pdo->prepare(
        "SELECT SUM(status = 'no_show') AS no_shows, SUM(status IN ('completed','no_show')) AS finished
           FROM bookings WHERE booking_date BETWEEN ? AND ?"
    );
    $week->execute([$now->modify('-7 days')->format('Y-m-d'), $now->modify('-1 day')->format('Y-m-d')]);
    $w = $week->fetch();

    // Hourly occupancy today: rooms held in each hour.
    $hours = [];
    $stmt = $pdo->prepare(
        "SELECT start_time, end_time FROM bookings
          WHERE booking_date = ? AND status IN ('reserved','checked_in','completed')"
    );
    $stmt->execute([$today]);
    $rows = $stmt->fetchAll();
    for ($h = intdiv($open, 60); $h < intdiv($close, 60); $h++) {
        $s = $h * 60; $e = $s + 60; $used = 0;
        foreach ($rows as $r) {
            $used += max(0, min($e, minutes_of($r['end_time'])) - max($s, minutes_of($r['start_time'])));
        }
        $hours[$h] = $roomCount ? min(100, round($used / ($roomCount * 60) * 100)) : 0;
    }

    $top = $pdo->prepare(
        "SELECT r.code, r.floor, COUNT(b.id) AS n,
                COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(b.end_time, b.start_time))), 0) / 3600 AS hours
           FROM rooms r
           LEFT JOIN bookings b ON b.room_id = r.id AND b.status IN ('checked_in','completed')
                AND b.booking_date >= ?
          WHERE r.is_active = 1
          GROUP BY r.id ORDER BY hours DESC LIMIT 6"
    );
    $top->execute([$now->modify('-30 days')->format('Y-m-d')]);

    $suspended = 0;
    foreach ($pdo->query("SELECT id FROM users WHERE role = 'student'")->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        if (user_suspended_until($pdo, (int) $uid)) $suspended++;
    }

    $live = array_count_values(array_column($rooms, 'live'));

    return [
        'bookings_today' => (int) $day['kept'],
        'cancelled_today' => (int) $day['cancelled'],
        'utilisation' => $roomCount ? round($day['minutes'] / ($roomCount * ($close - $open)) * 100) : 0,
        'in_use' => ($live['in_use'] ?? 0) + ($live['awaiting'] ?? 0),
        'room_count' => $roomCount,
        'people' => array_sum(array_column($rooms, 'occupants')),
        'noshow_rate' => (int) $w['finished'] ? round($w['no_shows'] / $w['finished'] * 100) : 0,
        'noshows_week' => (int) $w['no_shows'],
        'suspended' => $suspended,
        'hours' => $hours,
        'top_rooms' => $top->fetchAll(),
    ];
}

function admin_recent_log(PDO $pdo, int $limit = 8): array
{
    $stmt = $pdo->prepare(
        'SELECT l.*, u.name FROM admin_log l JOIN users u ON u.id = l.admin_id ORDER BY l.id DESC LIMIT ' . (int) $limit
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

/* ======================================================================
 * Bookings
 * ==================================================================== */

function admin_bookings(PDO $pdo, array $f): array
{
    $sql = "SELECT b.*, r.code, r.floor, u.name, u.student_id
              FROM bookings b
              JOIN rooms r ON r.id = b.room_id
              JOIN users u ON u.id = b.user_id
             WHERE b.booking_date = ?";
    $params = [$f['date']];

    if ($f['status'] !== '') {
        $sql .= ' AND b.status = ?';
        $params[] = $f['status'];
    }
    if ($f['floor']) {
        $sql .= ' AND r.floor = ?';
        $params[] = $f['floor'];
    }
    if ($f['q'] !== '') {
        $sql .= ' AND (u.name LIKE ? OR u.student_id LIKE ? OR r.code LIKE ? OR b.purpose LIKE ?)';
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $sql .= ' ORDER BY b.start_time, r.floor, r.map_slot LIMIT 300';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function admin_cancel_booking(PDO $pdo, array $admin, int $bookingId, string $reason): array
{
    return in_transaction($pdo, function (PDO $pdo) use ($admin, $bookingId, $reason) {
        $stmt = $pdo->prepare(
            'SELECT b.*, r.code, u.student_id FROM bookings b
               JOIN rooms r ON r.id = b.room_id JOIN users u ON u.id = b.user_id
              WHERE b.id = ? FOR UPDATE'
        );
        $stmt->execute([$bookingId]);
        $b = $stmt->fetch() ?: throw new BookingError('Booking not found.');
        if (!in_array($b['status'], ['reserved', 'checked_in'], true)) {
            throw new BookingError('Only active bookings can be cancelled.');
        }
        $pdo->prepare("UPDATE bookings SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ? WHERE id = ?")
            ->execute([$admin['id'], $bookingId]);
        admin_log($pdo, (int) $admin['id'], 'booking.cancel', sprintf(
            'Cancelled #%d · Room %s · %s %s–%s · %s%s',
            $bookingId, $b['code'], $b['booking_date'], short_time($b['start_time']), short_time($b['end_time']),
            $b['student_id'], $reason !== '' ? ' · ' . $reason : ''
        ));
        return $b;
    });
}

/* ======================================================================
 * Rooms
 * ==================================================================== */

function admin_rooms(PDO $pdo): array
{
    return $pdo->query(
        "SELECT r.*,
                (SELECT COUNT(*) FROM bookings b WHERE b.room_id = r.id AND b.status IN ('reserved','checked_in')) AS upcoming,
                (SELECT COUNT(*) FROM bookings b WHERE b.room_id = r.id AND b.status = 'completed'
                   AND b.booking_date >= CURDATE() - INTERVAL 30 DAY) AS used_30d
           FROM rooms r ORDER BY r.floor, r.map_slot"
    )->fetchAll();
}

function free_map_slots(PDO $pdo): array
{
    $taken = [];
    foreach ($pdo->query('SELECT floor, map_slot FROM rooms')->fetchAll() as $r) {
        $taken[$r['floor'] . '-' . $r['map_slot']] = true;
    }
    $free = [];
    foreach (FLOORS as $f) {
        foreach (array_keys(floor_slots()) as $slot) {
            if ($f === 1 && $slot <= 3) continue; // lobby
            if (!isset($taken["$f-$slot"])) $free[] = [$f, $slot];
        }
    }
    return $free;
}

/** Validates room form input. Returns clean values or throws BookingError. */
function room_input(array $in): array
{
    $cap = (int) ($in['capacity'] ?? 0);
    if ($cap < 1 || $cap > 30) {
        throw new BookingError('Capacity must be between 1 and 30.');
    }
    $wing = trim((string) ($in['wing'] ?? ''));
    if (!in_array($wing, ['West Wing', 'Central', 'East Wing'], true)) {
        throw new BookingError('Choose a wing.');
    }
    return [
        'capacity' => $cap,
        'wing' => $wing,
        'has_projector' => (int) !empty($in['has_projector']),
        'has_monitor' => (int) !empty($in['has_monitor']),
        'has_whiteboard' => (int) !empty($in['has_whiteboard']),
    ];
}

/* ======================================================================
 * Students
 * ==================================================================== */

function admin_students(PDO $pdo, string $q): array
{
    $since = now_dt()->modify('-' . NOSHOW_WINDOW_DAYS . ' days')->format('Y-m-d');
    $sql = "SELECT u.*,
                   (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id) AS total,
                   (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id AND b.status IN ('reserved','checked_in')) AS upcoming,
                   (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id AND b.status = 'no_show'
                       AND b.booking_date >= ? AND TIMESTAMP(b.booking_date, b.start_time) > COALESCE(u.noshow_reset_at, '1000-01-01')) AS recent_noshows
              FROM users u";
    $params = [$since];
    if ($q !== '') {
        $sql .= ' WHERE u.name LIKE ? OR u.student_id LIKE ? OR u.email LIKE ?';
        $like = '%' . addcslashes($q, '%_\\') . '%';
        array_push($params, $like, $like, $like);
    }
    $sql .= " ORDER BY u.role = 'admin' DESC, recent_noshows DESC, u.name";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['suspended_until'] = $r['role'] === 'student' ? user_suspended_until($pdo, (int) $r['id']) : null;
    }
    return $rows;
}
