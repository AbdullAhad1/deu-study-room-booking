<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Rules that need no database: shape of the requested window and display state. */
final class BookingWindowTest extends TestCase
{
    protected function setUp(): void
    {
        Clock::freeze('2026-12-08 10:05');
    }

    protected function tearDown(): void
    {
        Clock::reset();
    }

    public function testAcceptsAValidFutureWindow(): void
    {
        assert_valid_window('2026-12-08', '11:00', '13:00');
        $this->addToAssertionCount(1);
    }

    /** @dataProvider invalidWindows */
    public function testRejectsInvalidWindows(string $date, string $start, string $end, string $message): void
    {
        try {
            assert_valid_window($date, $start, $end);
            $this->fail('Expected BookingError');
        } catch (BookingError $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public static function invalidWindows(): array
    {
        return [
            'end before start'      => ['2026-12-08', '14:00', '13:00', 'End time must be after'],
            'longer than 3 hours'   => ['2026-12-08', '11:00', '14:30', 'at most 3h'],
            'before opening'        => ['2026-12-08', '07:30', '09:00', 'Times must be between'],
            'off the 30-min grid'   => ['2026-12-08', '11:15', '12:00', 'Times must be between'],
            'date in the past'      => ['2026-12-07', '11:00', '12:00', 'already passed'],
            'beyond 14 days'        => ['2026-12-23', '11:00', '12:00', 'up to 14 days'],
            'start already passed'  => ['2026-12-08', '09:30', '10:30', 'start time has already passed'],
            'invalid date'          => ['2026-13-01', '11:00', '12:00', 'valid date'],
        ];
    }

    public function testSlotThatStartedMomentsAgoIsStillBookable(): void
    {
        // 10:00 started 5 minutes ago; check-in grace is 15 minutes.
        assert_valid_window('2026-12-08', '10:00', '11:00');
        $this->addToAssertionCount(1);
    }

    public function testBookingStateFollowsTheCheckInWindow(): void
    {
        $b = ['status' => 'reserved', 'booking_date' => '2026-12-08', 'start_time' => '10:30:00'];

        Clock::freeze('2026-12-08 10:15');
        $this->assertSame('upcoming', booking_state($b)[0]);

        Clock::freeze('2026-12-08 10:20'); // opens 10 min early
        $this->assertSame('checkin', booking_state($b)[0]);

        Clock::freeze('2026-12-08 10:45'); // closes 15 min after start
        $this->assertSame('checkin', booking_state($b)[0]);

        $this->assertSame('in_use', booking_state(['status' => 'checked_in'] + $b)[0]);
        $this->assertSame('no_show', booking_state(['status' => 'no_show'] + $b)[0]);
    }
}
