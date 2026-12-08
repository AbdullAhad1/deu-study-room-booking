<?php
/**
 * Handles every admin mutation (POST only), logs it, then redirects back.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/admin.php';

$admin = require_admin();
verify_csrf();

$pdo = db();
$aid = (int) $admin['id'];
$action = (string) ($_POST['action'] ?? '');
$back = safe_back($_POST['back'] ?? null, 'admin.php');

try {
    switch ($action) {

        /* ---------- Bookings ---------- */
        case 'booking.cancel':
            $reason = mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 80);
            $b = admin_cancel_booking($pdo, $admin, (int) ($_POST['booking_id'] ?? 0), $reason);
            flash('success', "Booking for Room {$b['code']} ({$b['student_id']}) was cancelled.");
            break;

        /* ---------- Rooms ---------- */
        case 'room.update':
            $id = (int) ($_POST['room_id'] ?? 0);
            $data = room_input($_POST);
            $room = $pdo->prepare('SELECT * FROM rooms WHERE id = ?');
            $room->execute([$id]);
            $room = $room->fetch() ?: throw new BookingError('Room not found.');

            $tooBig = $pdo->prepare(
                "SELECT COUNT(*) FROM bookings WHERE room_id = ? AND status IN ('reserved','checked_in') AND headcount > ?"
            );
            $tooBig->execute([$id, $data['capacity']]);
            if ($n = (int) $tooBig->fetchColumn()) {
                throw new BookingError("$n upcoming booking(s) have more people than {$data['capacity']}. Cancel them first or keep the capacity.");
            }

            $pdo->prepare(
                'UPDATE rooms SET capacity = ?, wing = ?, has_projector = ?, has_monitor = ?, has_whiteboard = ? WHERE id = ?'
            )->execute([...array_values($data), $id]);
            admin_log($pdo, $aid, 'room.update', "Room {$room['code']}: {$data['capacity']} seats, {$data['wing']}");
            flash('success', "Room {$room['code']} updated.");
            break;

        case 'room.toggle':
            $id = (int) ($_POST['room_id'] ?? 0);
            $msg = in_transaction($pdo, function (PDO $pdo) use ($id, $aid) {
                $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $room = $stmt->fetch() ?: throw new BookingError('Room not found.');

                if ($room['is_active']) {
                    $cancel = $pdo->prepare(
                        "UPDATE bookings SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?
                          WHERE room_id = ? AND status = 'reserved'"
                    );
                    $cancel->execute([$aid, $id]);
                    $n = $cancel->rowCount();
                    $pdo->prepare('UPDATE rooms SET is_active = 0 WHERE id = ?')->execute([$id]);
                    admin_log($pdo, $aid, 'room.close', "Closed Room {$room['code']}, cancelled $n reservation(s)");
                    return "Room {$room['code']} is closed for booking" . ($n ? " and $n reservation(s) were cancelled." : '.');
                }
                $pdo->prepare('UPDATE rooms SET is_active = 1 WHERE id = ?')->execute([$id]);
                admin_log($pdo, $aid, 'room.open', "Reopened Room {$room['code']}");
                return "Room {$room['code']} is open for booking again.";
            });
            flash('success', $msg);
            break;

        case 'room.create':
            [$floor, $slot] = array_map('intval', explode('-', (string) ($_POST['position'] ?? '0-0')) + [0, 0]);
            $free = array_map(static fn($p) => "{$p[0]}-{$p[1]}", free_map_slots($pdo));
            if (!in_array("$floor-$slot", $free, true)) {
                throw new BookingError('That position on the floor plan is not free.');
            }
            $data = room_input($_POST);
            $code = sprintf('%d%02d', $floor, $slot);
            $exists = $pdo->prepare('SELECT 1 FROM rooms WHERE code = ?');
            $exists->execute([$code]);
            if ($exists->fetchColumn()) {
                $code = sprintf('%d%02d', $floor, $slot + 10);
            }
            $pdo->prepare(
                'INSERT INTO rooms (code, floor, wing, capacity, map_slot, has_projector, has_monitor, has_whiteboard)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$code, $floor, $data['wing'], $data['capacity'], $slot, $data['has_projector'], $data['has_monitor'], $data['has_whiteboard']]);
            admin_log($pdo, $aid, 'room.create', "Added Room $code ({$data['capacity']} seats)");
            flash('success', "Room $code added to floor $floor.");
            break;

        /* ---------- Notices ---------- */
        case 'notice.save':
            $id = (int) ($_POST['notice_id'] ?? 0);
            $category = (string) ($_POST['category'] ?? '');
            $title = trim((string) ($_POST['title'] ?? ''));
            $summary = trim((string) ($_POST['summary'] ?? ''));
            $body = trim(str_replace("\r\n", "\n", (string) ($_POST['body'] ?? '')));
            $pinned = (int) !empty($_POST['is_pinned']);

            remember_input(compact('category', 'title', 'summary', 'body') + ['is_pinned' => $pinned]);
            if (!in_array($category, ['announcement', 'guideline', 'maintenance'], true)) {
                throw new BookingError('Choose a category.');
            }
            if (mb_strlen($title) < 4 || mb_strlen($title) > 160) {
                throw new BookingError('Title must be 4–160 characters.');
            }
            if (mb_strlen($summary) < 4 || mb_strlen($summary) > 255) {
                throw new BookingError('Summary must be 4–255 characters.');
            }
            if (mb_strlen($body) < 10) {
                throw new BookingError('Write the notice body (at least 10 characters).');
            }
            forget_input();

            if ($id) {
                $pdo->prepare('UPDATE notices SET category = ?, title = ?, summary = ?, body = ?, is_pinned = ? WHERE id = ?')
                    ->execute([$category, $title, $summary, $body, $pinned, $id]);
                admin_log($pdo, $aid, 'notice.update', "Edited notice “{$title}”");
                flash('success', 'Notice updated.');
            } else {
                $pdo->prepare('INSERT INTO notices (category, title, summary, body, is_pinned, published_at) VALUES (?, ?, ?, ?, ?, NOW())')
                    ->execute([$category, $title, $summary, $body, $pinned]);
                admin_log($pdo, $aid, 'notice.create', "Published notice “{$title}”");
                flash('success', 'Notice published.');
            }
            $back = 'admin.php?view=notices';
            break;

        case 'notice.pin':
            $id = (int) ($_POST['notice_id'] ?? 0);
            $pdo->prepare('UPDATE notices SET is_pinned = 1 - is_pinned WHERE id = ?')->execute([$id]);
            $n = $pdo->prepare('SELECT title, is_pinned FROM notices WHERE id = ?');
            $n->execute([$id]);
            $n = $n->fetch() ?: throw new BookingError('Notice not found.');
            admin_log($pdo, $aid, 'notice.pin', ($n['is_pinned'] ? 'Pinned' : 'Unpinned') . " “{$n['title']}”");
            flash('success', $n['is_pinned'] ? 'Notice pinned to the top.' : 'Notice unpinned.');
            break;

        case 'notice.delete':
            $id = (int) ($_POST['notice_id'] ?? 0);
            $n = $pdo->prepare('SELECT title FROM notices WHERE id = ?');
            $n->execute([$id]);
            $title = $n->fetchColumn() ?: throw new BookingError('Notice not found.');
            $pdo->prepare('DELETE FROM notices WHERE id = ?')->execute([$id]);
            admin_log($pdo, $aid, 'notice.delete', "Deleted notice “{$title}”");
            flash('success', 'Notice deleted.');
            break;

        /* ---------- Students ---------- */
        case 'user.lift':
            $id = (int) ($_POST['user_id'] ?? 0);
            $u = $pdo->prepare("SELECT student_id, name FROM users WHERE id = ? AND role = 'student'");
            $u->execute([$id]);
            $u = $u->fetch() ?: throw new BookingError('Student not found.');
            $pdo->prepare('UPDATE users SET noshow_reset_at = NOW() WHERE id = ?')->execute([$id]);
            admin_log($pdo, $aid, 'user.lift', "Cleared no-shows for {$u['student_id']} ({$u['name']})");
            flash('success', "No-shows cleared for {$u['name']}. They can book again.");
            break;

        case 'user.role':
            $id = (int) ($_POST['user_id'] ?? 0);
            if ($id === $aid) {
                throw new BookingError('You cannot change your own role.');
            }
            $u = $pdo->prepare('SELECT student_id, name, role FROM users WHERE id = ?');
            $u->execute([$id]);
            $u = $u->fetch() ?: throw new BookingError('User not found.');
            $role = $u['role'] === 'admin' ? 'student' : 'admin';
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $id]);
            admin_log($pdo, $aid, 'user.role', "{$u['student_id']} ({$u['name']}) is now $role");
            flash('success', $role === 'admin' ? "{$u['name']} now has admin access." : "{$u['name']}'s admin access was removed.");
            break;

        default:
            flash('error', 'Unknown action.');
    }
} catch (BookingError $e) {
    flash('error', $e->getMessage());
}

redirect($back);
