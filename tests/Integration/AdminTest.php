<?php
declare(strict_types=1);

final class AdminTest extends DatabaseTestCase
{
    public function testOnlyAdminAccountsAreAdmins(): void
    {
        $this->assertTrue(is_admin($this->user('admin')));
        $this->assertFalse(is_admin($this->user('20241234')));
        $this->assertFalse(is_admin(null));
    }

    public function testStaffCancellationIsRecordedAndLogged(): void
    {
        $admin = $this->user('admin');
        $id = $this->book('20241234', '302', self::TOMORROW, '13:00', '15:00');

        admin_cancel_booking($this->pdo, $admin, $id, 'Projector repair');

        $row = $this->pdo->query("SELECT status, cancelled_by FROM bookings WHERE id = $id")->fetch();
        $this->assertSame('cancelled', $row['status']);
        $this->assertSame((int) $admin['id'], (int) $row['cancelled_by']);

        $log = admin_recent_log($this->pdo, 1)[0];
        $this->assertSame('booking.cancel', $log['action']);
        $this->assertStringContainsString('Projector repair', $log['detail']);
    }

    public function testCannotCancelFinishedBookings(): void
    {
        $id = $this->insertBooking('20241234', '302', '2026-12-07', '10:00', '11:00', 'completed');
        $this->expectBookingError('Only active bookings',
            fn() => admin_cancel_booking($this->pdo, $this->user('admin'), $id, ''));
    }

    public function testSuspensionCanBeLiftedWithoutDeletingHistory(): void
    {
        foreach (['2026-12-01', '2026-12-03', '2026-12-05'] as $day) {
            $this->insertBooking('20241234', '302', $day, '10:00', '11:00', 'no_show');
        }
        $uid = (int) $this->user('20241234')['id'];
        $this->assertNotNull(user_suspended_until($this->pdo, $uid));

        $this->pdo->prepare('UPDATE users SET noshow_reset_at = ? WHERE id = ?')->execute([self::NOW, $uid]);

        $this->assertNull(user_suspended_until($this->pdo, $uid));
        $this->assertSame(3, (int) $this->pdo->query("SELECT COUNT(*) FROM bookings WHERE user_id = $uid AND status = 'no_show'")->fetchColumn());
    }

    public function testRoomInputValidation(): void
    {
        $clean = room_input(['capacity' => '6', 'wing' => 'East Wing', 'has_projector' => '1']);
        $this->assertSame(['capacity' => 6, 'wing' => 'East Wing', 'has_projector' => 1, 'has_monitor' => 0, 'has_whiteboard' => 0], $clean);

        $this->expectException(BookingError::class);
        room_input(['capacity' => '0', 'wing' => 'East Wing']);
    }

    public function testEveryFloorPlanSlotIsInUse(): void
    {
        // 1F has a lobby in slots 1-3, so 4 + 4 × 7 = 32 rooms fill the building.
        $this->assertSame([], free_map_slots($this->pdo));
    }

    public function testOverviewCountsTodaysActivity(): void
    {
        $this->insertBooking('20241234', '302', self::TODAY, '09:30', '11:00', 'checked_in');
        $this->insertBooking('20231001', '303', self::TODAY, '13:00', '14:00', 'reserved');
        $this->insertBooking('20221456', '301', self::TODAY, '15:00', '16:00', 'cancelled');

        $o = admin_overview($this->pdo);
        $this->assertSame(2, $o['bookings_today']);
        $this->assertSame(1, $o['cancelled_today']);
        $this->assertSame(1, $o['in_use']);
        $this->assertSame(32, $o['room_count']);
    }
}
