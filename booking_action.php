<?php
/**
 * Handles every booking mutation (POST only), then redirects back.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
verify_csrf();

$pdo = db();
$uid = (int) $user['id'];
$action = (string) ($_POST['action'] ?? '');
$bookingId = (int) ($_POST['booking_id'] ?? 0);
$back = safe_back($_POST['back'] ?? null, 'bookings.php');

try {
    switch ($action) {
        case 'create':
            create_booking($pdo, $user, $_POST);
            $room = find_room($pdo, (int) $_POST['room_id']);
            flash('success', sprintf(
                'Room %s is booked for %s, %s–%s. Check in within %d minutes of the start time.',
                $room['code'] ?? '',
                day_label((string) $_POST['date']),
                $_POST['start'],
                $_POST['end'],
                CHECKIN_GRACE_MINUTES
            ));
            redirect('bookings.php');

        case 'cancel':
            cancel_booking($pdo, $uid, $bookingId);
            flash('success', 'Your booking was cancelled and the room has been released.');
            break;

        case 'checkin':
            checkin_booking($pdo, $uid, $bookingId);
            flash('success', 'Checked in. Enjoy your session.');
            break;

        case 'checkout':
            checkout_booking($pdo, $uid, $bookingId);
            flash('success', 'Checked out. Thanks for releasing the room early.');
            break;

        case 'extend':
            $newEnd = extend_booking($pdo, $uid, $bookingId);
            flash('success', "Extended until $newEnd.");
            break;

        case 'reschedule':
            reschedule_booking($pdo, $uid, $bookingId, (string) ($_POST['start'] ?? ''), (string) ($_POST['end'] ?? ''));
            flash('success', 'Booking time updated.');
            break;

        default:
            flash('error', 'Unknown action.');
    }
} catch (BookingError $e) {
    if ($action === 'create') {
        remember_input(array_intersect_key($_POST, array_flip(['date', 'start', 'end', 'purpose', 'participants'])));
    }
    flash('error', $e->getMessage());
}

redirect($back);
