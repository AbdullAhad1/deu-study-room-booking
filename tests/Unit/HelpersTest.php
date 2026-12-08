<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase
{
    protected function tearDown(): void
    {
        Clock::reset();
    }

    public function testMinutesAndClockTimeRoundTrip(): void
    {
        $this->assertSame(870, minutes_of('14:30'));
        $this->assertSame(870, minutes_of('14:30:00'));
        $this->assertSame('14:30', hhmm(870));
        $this->assertSame('08:05', hhmm(minutes_of('08:05')));
    }

    public function testTimeSlotsCoverOpeningHoursInThirtyMinuteSteps(): void
    {
        $slots = time_slots();
        $this->assertSame(OPEN_TIME, $slots[0]);
        $this->assertSame(CLOSE_TIME, end($slots));
        $this->assertCount(29, $slots); // 08:00 … 22:00
        $this->assertContains('13:30', $slots);
        $this->assertNotContains('13:15', $slots);
    }

    /** @dataProvider durations */
    public function testFormatsDurations(int $minutes, string $expected): void
    {
        $this->assertSame($expected, fmt_duration($minutes));
    }

    public static function durations(): array
    {
        return [[30, '30m'], [60, '1h'], [90, '1h 30m'], [300, '5h']];
    }

    public function testValidatesCalendarDates(): void
    {
        $this->assertTrue(is_valid_date('2026-12-08'));
        $this->assertFalse(is_valid_date('2026-02-30'));
        $this->assertFalse(is_valid_date('08/12/2026'));
        $this->assertFalse(is_valid_date(''));
    }

    public function testDayLabelIsRelativeToTheFrozenClock(): void
    {
        Clock::freeze('2026-12-08 09:00');
        $this->assertSame('Today, Dec 8', day_label('2026-12-08'));
        $this->assertSame('Tomorrow, Dec 9', day_label('2026-12-09'));
        $this->assertSame('Fri, Dec 11', day_label('2026-12-11'));
    }

    public function testParticipantsAreDeduplicatedAndExcludeTheBooker(): void
    {
        $ids = parse_participants("20231001, 20221456;20231001\n20241234", '20241234');
        $this->assertSame(['20231001', '20221456'], $ids);
        $this->assertSame([], parse_participants('   ', '20241234'));
    }

    public function testRejectsMalformedParticipantIds(): void
    {
        $this->expectException(BookingError::class);
        parse_participants('20231001, abc', '20241234');
    }

    public function testHtmlEscaping(): void
    {
        $this->assertSame('&lt;script&gt;&quot;x&quot;', e('<script>"x"'));
    }

    public function testSafeBackOnlyAllowsOwnPages(): void
    {
        $this->assertSame('bookings.php?tab=past', safe_back('bookings.php?tab=past', 'index.php'));
        $this->assertSame('index.php', safe_back('https://evil.example/', 'index.php'));
        $this->assertSame('index.php', safe_back('//evil.example', 'index.php'));
        $this->assertSame('index.php', safe_back(null, 'index.php'));
    }
}
