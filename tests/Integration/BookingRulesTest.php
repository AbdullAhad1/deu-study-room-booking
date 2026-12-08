<?php
declare(strict_types=1);

/**
 * End-to-end booking rules against a real MySQL database.
 * Clock: Tue 8 Dec 2026, 10:05. Room 304 seats 4; Room 302 seats 8.
 */
final class BookingRulesTest extends DatabaseTestCase
{
    private const AHAD = '20241234';
    private const MINJI = '20231001';

    public function testCreatesABooking(): void
    {
        $id = $this->book(self::AHAD, '302', self::TOMORROW, '13:00', '15:00', ['participants' => '20231001, 20221456']);

        $row = $this->pdo->query("SELECT * FROM bookings WHERE id = $id")->fetch();
        $this->assertSame('reserved', $row['status']);
        $this->assertSame(3, (int) $row['headcount']);
        $this->assertSame('13:00:00', $row['start_time']);
    }

    public function testRejectsOverlappingBookingInTheSameRoom(): void
    {
        $this->book(self::AHAD, '302', self::TOMORROW, '13:00', '15:00');
        $this->expectBookingError('already booked from 13:00 to 15:00',
            fn() => $this->book(self::MINJI, '302', self::TOMORROW, '14:30', '16:00'));
    }

    public function testAllowsBackToBackBookings(): void
    {
        $this->book(self::AHAD, '302', self::TOMORROW, '13:00', '15:00');
        $id = $this->book(self::MINJI, '302', self::TOMORROW, '15:00', '16:00');
        $this->assertSame('reserved', $this->bookingStatus($id));
    }

    public function testStudentCannotBeInTwoRoomsAtOnce(): void
    {
        $this->book(self::AHAD, '302', self::TOMORROW, '13:00', '15:00');
        $this->expectBookingError('You already have Room 302',
            fn() => $this->book(self::AHAD, '303', self::TOMORROW, '14:00', '15:00'));
    }

    public function testGroupCannotExceedRoomCapacity(): void
    {
        $this->expectBookingError('seats 4 people; your group has 5',
            fn() => $this->book(self::AHAD, '304', self::TOMORROW, '13:00', '14:00',
                ['participants' => '20231001 20221456 20240877 20211320']));
    }

    public function testDailyLimitIsFiveHours(): void
    {
        $this->book(self::AHAD, '302', self::TOMORROW, '09:00', '12:00');
        $this->book(self::AHAD, '302', self::TOMORROW, '13:00', '15:00');
        $this->expectBookingError('Daily limit is 5h',
            fn() => $this->book(self::AHAD, '303', self::TOMORROW, '16:00', '16:30'));
    }

    public function testRequiresAgreementToRules(): void
    {
        $this->expectBookingError('agree to the study room rules',
            fn() => $this->book(self::AHAD, '302', self::TOMORROW, '13:00', '14:00', ['agree' => '']));
    }

    public function testCancellingReleasesTheSlot(): void
    {
        $uid = (int) $this->user(self::AHAD)['id'];
        $id = $this->book(self::AHAD, '302', self::TOMORROW, '13:00', '15:00');
        cancel_booking($this->pdo, $uid, $id);

        $this->assertSame('cancelled', $this->bookingStatus($id));
        $other = $this->book(self::MINJI, '302', self::TOMORROW, '13:00', '15:00');
        $this->assertSame('reserved', $this->bookingStatus($other));
    }

    public function testCannotCancelSomeoneElsesBooking(): void
    {
        $id = $this->book(self::AHAD, '302', self::TOMORROW, '13:00', '15:00');
        $this->expectBookingError('Booking not found',
            fn() => cancel_booking($this->pdo, (int) $this->user(self::MINJI)['id'], $id));
    }

    public function testCheckInOnlyInsideTheWindow(): void
    {
        $uid = (int) $this->user(self::AHAD)['id'];
        $id = $this->book(self::AHAD, '302', self::TODAY, '11:00', '12:00');

        $this->expectBookingError('Check-in opens at 10:50', fn() => checkin_booking($this->pdo, $uid, $id));

        Clock::freeze('2026-12-08 10:55');
        checkin_booking($this->pdo, $uid, $id);
        $this->assertSame('checked_in', $this->bookingStatus($id));
    }

    public function testUnclaimedBookingBecomesNoShowAfterGracePeriod(): void
    {
        $id = $this->book(self::AHAD, '302', self::TODAY, '11:00', '12:00');

        Clock::freeze('2026-12-08 11:14');
        sync_booking_states($this->pdo);
        $this->assertSame('reserved', $this->bookingStatus($id));

        Clock::freeze('2026-12-08 11:16');
        sync_booking_states($this->pdo);
        $this->assertSame('no_show', $this->bookingStatus($id));
    }

    public function testCheckedInSessionCompletesAtEndTime(): void
    {
        $id = $this->insertBooking(self::AHAD, '302', self::TODAY, '09:30', '10:30', 'checked_in');
        Clock::freeze('2026-12-08 10:30');
        sync_booking_states($this->pdo);
        $this->assertSame('completed', $this->bookingStatus($id));
    }

    public function testEarlyCheckOutReleasesTheRestOfTheBooking(): void
    {
        $uid = (int) $this->user(self::AHAD)['id'];
        $id = $this->insertBooking(self::AHAD, '302', self::TODAY, '09:30', '12:00', 'checked_in');

        checkout_booking($this->pdo, $uid, $id); // 10:05 → rounded up to 10:30
        $row = $this->pdo->query("SELECT status, end_time FROM bookings WHERE id = $id")->fetch();
        $this->assertSame('completed', $row['status']);
        $this->assertSame('10:30:00', $row['end_time']);

        $next = $this->book(self::MINJI, '302', self::TODAY, '10:30', '11:30');
        $this->assertSame('reserved', $this->bookingStatus($next));
    }

    public function testExtendIsBlockedByTheNextBooking(): void
    {
        $uid = (int) $this->user(self::AHAD)['id'];
        $id = $this->book(self::AHAD, '302', self::TOMORROW, '13:00', '14:00');

        $this->assertSame('14:30', extend_booking($this->pdo, $uid, $id));

        $this->book(self::MINJI, '302', self::TOMORROW, '14:30', '15:30');
        $this->expectBookingError('already booked from 14:30', fn() => extend_booking($this->pdo, $uid, $id));
    }

    public function testThreeNoShowsSuspendBooking(): void
    {
        foreach (['2026-12-01', '2026-12-03', '2026-12-05'] as $day) {
            $this->insertBooking(self::AHAD, '302', $day, '10:00', '11:00', 'no_show');
        }
        $uid = (int) $this->user(self::AHAD)['id'];

        $this->assertSame('2026-12-19 10:00', user_suspended_until($this->pdo, $uid)->format('Y-m-d H:i'));
        $this->expectBookingError('Booking is suspended until Dec 19',
            fn() => $this->book(self::AHAD, '302', self::TOMORROW, '13:00', '14:00'));
    }

    public function testTwoNoShowsOnlyWarn(): void
    {
        $this->insertBooking(self::AHAD, '302', '2026-12-01', '10:00', '11:00', 'no_show');
        $this->insertBooking(self::AHAD, '302', '2026-12-03', '10:00', '11:00', 'no_show');
        $uid = (int) $this->user(self::AHAD)['id'];

        $this->assertNull(user_suspended_until($this->pdo, $uid));
        $this->assertSame(2, user_noshow_count($this->pdo, $uid));
    }

    public function testLiveStatusReportsRoomsInUse(): void
    {
        $this->insertBooking(self::AHAD, '302', self::TODAY, '09:30', '11:00', 'checked_in');
        $this->insertBooking(self::MINJI, '303', self::TODAY, '15:00', '16:00', 'reserved');

        $byCode = array_column(rooms_live_status($this->pdo), null, 'code');
        $this->assertSame('in_use', $byCode['302']['live']);
        $this->assertSame('11:00', $byCode['302']['until']);
        $this->assertSame('later', $byCode['303']['live']);
        $this->assertSame('15:00', $byCode['303']['next_start']);
        $this->assertSame('empty', $byCode['301']['live']);
    }
}
