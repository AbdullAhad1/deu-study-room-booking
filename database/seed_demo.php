<?php
/**
 * Fills the bookings table with realistic demo data relative to *now*,
 * so the dashboard has rooms in use, upcoming reservations and history.
 *
 * Usage:  php database/seed_demo.php
 *         (XAMPP on Windows: C:\xampp\php\php.exe database\seed_demo.php)
 *
 * This deletes all existing bookings. Development only.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/config.php';
date_default_timezone_set(APP_TIMEZONE);
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/db.php';

$pdo = db();
mt_srand(2026);

$users = $pdo->query("SELECT id, student_id FROM users WHERE role = 'student'")->fetchAll(PDO::FETCH_KEY_PAIR);
$users = array_flip($users); // student_id => id
$demo = $users['20241234'] ?? exit("Demo user 20241234 not found. Import database/schema.sql first.\n");
$others = array_values(array_diff($users, [$demo]));
$rooms = $pdo->query('SELECT code, id FROM rooms WHERE is_active = 1')->fetchAll(PDO::FETCH_KEY_PAIR);
$roomCaps = $pdo->query('SELECT id, capacity FROM rooms')->fetchAll(PDO::FETCH_KEY_PAIR);

$pdo->exec('DELETE FROM bookings');
$pdo->exec('UPDATE users SET noshow_reset_at = NULL');
$pdo->exec('ALTER TABLE bookings AUTO_INCREMENT = 1');

$open = minutes_of(OPEN_TIME);
$close = minutes_of(CLOSE_TIME);
$now = now_dt();
$nowMin = (int) $now->format('G') * 60 + (int) $now->format('i');
$slot = intdiv($nowMin, SLOT_MINUTES) * SLOT_MINUTES;
$today = $now->format('Y-m-d');
$taken = []; // "roomId|date" => [[s,e], ...]

$purposes = ['SE group study', 'Capstone meeting', 'Algorithms review', 'DB project', 'OS exam prep',
             'Network lab report', 'Study group', 'Interview practice', 'Club meeting', 'Thesis discussion'];

$insert = $pdo->prepare(
    'INSERT INTO bookings (room_id, user_id, booking_date, start_time, end_time, purpose, participants, headcount, status, checked_in_at, checked_out_at, cancelled_at, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);

$add = function (int $roomId, int $userId, string $date, int $s, int $e, string $status, ?string $purpose = null)
    use (&$taken, $insert, $purposes, $roomCaps, $users, $open, $close): bool {
    $s = max($s, $open);
    $e = min($e, $close);
    if ($e <= $s) return false;
    $key = "$roomId|$date";
    foreach ($taken[$key] ?? [] as [$ts, $te]) {
        if ($s < $te && $e > $ts) return false;
    }
    if ($status !== 'cancelled') {
        $taken[$key][] = [$s, $e];
    }

    $head = mt_rand(1, (int) $roomCaps[$roomId]);
    $pool = array_values(array_diff(array_keys($users), [array_search($userId, $users, true)]));
    shuffle($pool);
    $parts = array_slice($pool, 0, min($head - 1, count($pool)));
    $head = 1 + count($parts);

    $startAt = "$date " . hhmm($s) . ':00';
    $endAt = "$date " . hhmm($e) . ':00';
    $insert->execute([
        $roomId, $userId, $date, hhmm($s) . ':00', hhmm($e) . ':00',
        $purpose ?? $purposes[array_rand($purposes)],
        $parts ? implode(', ', $parts) : null,
        $head,
        $status,
        in_array($status, ['checked_in', 'completed'], true) ? date('Y-m-d H:i:s', strtotime($startAt) + 180) : null,
        $status === 'completed' ? $endAt : null,
        $status === 'cancelled' ? date('Y-m-d H:i:s', strtotime($startAt) - 7200) : null,
        date('Y-m-d H:i:s', strtotime($startAt) - 86400),
    ]);
    return true;
};

$day = static fn(int $offset): string => $now->modify("$offset days")->format('Y-m-d');

/* ---------- History (past 12 days) ---------- */
for ($d = -12; $d <= -1; $d++) {
    foreach ($rooms as $roomId) {
        for ($i = 0; $i < mt_rand(0, 3); $i++) {
            $s = $open + mt_rand(0, 24) * 30;
            $add($roomId, $others[array_rand($others)], $day($d), $s, $s + mt_rand(2, 6) * 30, mt_rand(1, 45) === 1 ? 'no_show' : 'completed');
        }
    }
}
$add($rooms['302'], $demo, $day(-1), 10 * 60, 12 * 60, 'completed', 'SE project prep');
$add($rooms['304'], $demo, $day(-3), 15 * 60, 17 * 60, 'completed', 'Algorithms review');
$add($rooms['504'], $demo, $day(-5), 13 * 60, 14 * 60 + 30, 'completed', 'DB project');
$add($rooms['305'], $demo, $day(-9), 18 * 60, 19 * 60, 'no_show', 'Study group');
$add($rooms['301'], $demo, $day(-2), 9 * 60, 10 * 60, 'cancelled', 'Capstone meeting');

/* ---------- Today ---------- */
$isOpenNow = $nowMin >= $open && $nowMin < $close - SLOT_MINUTES;

foreach ($rooms as $code => $roomId) {
    // Finished sessions earlier today
    if ($nowMin > $open + 120 && mt_rand(0, 1)) {
        $s = $open + mt_rand(0, max(0, intdiv($slot - $open - 120, 30))) * 30;
        $add($roomId, $others[array_rand($others)], $today, $s, min($s + mt_rand(2, 4) * 30, $slot), 'completed');
    }
    // In use right now
    if ($isOpenNow && mt_rand(1, 100) <= 40) {
        $add($roomId, $others[array_rand($others)], $today, $slot - mt_rand(0, 2) * 30, $slot + mt_rand(1, 4) * 30, 'checked_in');
    }
    // Later today
    if (mt_rand(1, 100) <= 55) {
        $s = max($slot + 60, $open) + mt_rand(0, 6) * 30;
        $add($roomId, $others[array_rand($others)], $today, $s, $s + mt_rand(2, 5) * 30, 'reserved');
    }
}
if ($isOpenNow) {
    // Make sure the demo account has a live session to try Check out / Extend.
    $taken["{$rooms['302']}|$today"] = [];
    $pdo->prepare('DELETE FROM bookings WHERE room_id = ? AND booking_date = ? AND status IN (\'checked_in\',\'reserved\')')
        ->execute([$rooms['302'], $today]);
    $add($rooms['302'], $demo, $today, $slot - 30, $slot + 60, 'checked_in', 'SE project prep');
}

/* ---------- Upcoming days ---------- */
for ($d = 1; $d <= 4; $d++) {
    foreach ($rooms as $roomId) {
        for ($i = 0; $i < mt_rand(0, 2); $i++) {
            $s = $open + mt_rand(0, 24) * 30;
            $add($roomId, $others[array_rand($others)], $day($d), $s, $s + mt_rand(2, 6) * 30, 'reserved');
        }
    }
}
$add($rooms['304'], $demo, $day(1), 10 * 60, 12 * 60, 'reserved', 'SE group study');
$add($rooms['503'], $demo, $day(2), 14 * 60, 16 * 60, 'reserved', 'Capstone meeting');

$count = (int) $pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn();
echo "Seeded $count bookings around " . $now->format('Y-m-d H:i') . ' (' . APP_TIMEZONE . ").\n";
echo $isOpenNow ? "Rooms are open now, so some are marked in use.\n"
                : "Rooms are closed right now, so nothing is in use. Re-run during opening hours for a livelier dashboard.\n";
