<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Base class for tests that touch MySQL. Every test starts from a freshly
 * loaded copy of database/schema.sql (rooms, notices and accounts, no bookings)
 * with the clock frozen at Tuesday 8 December 2026, 10:05.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected const NOW = '2026-12-08 10:05:00';
    protected const TODAY = '2026-12-08';
    protected const TOMORROW = '2026-12-09';

    private static ?array $statements = null;

    protected PDO $pdo;

    protected function setUp(): void
    {
        if (TEST_DB_ERROR !== null) {
            $this->markTestSkipped('MySQL not available for integration tests: ' . TEST_DB_ERROR);
        }
        Clock::freeze(self::NOW);
        $this->pdo = db();
        $this->loadSchema();
    }

    protected function tearDown(): void
    {
        Clock::reset();
    }

    private function loadSchema(): void
    {
        if (self::$statements === null) {
            $sql = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
            $sql = str_replace('deu_room_booking', DB_NAME, $sql);
            $sql = preg_replace('/^--.*$/m', '', $sql);
            self::$statements = array_values(array_filter(
                array_map('trim', preg_split('/;\s*\n/', $sql)),
                static fn(string $s) => $s !== '' && !preg_match('/^(CREATE DATABASE|USE)\b/i', $s)
            ));
        }
        foreach (self::$statements as $statement) {
            $this->pdo->exec($statement);
        }
    }

    /* ---------- Lookups & fixtures ---------- */

    protected function user(string $studentId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE student_id = ?');
        $stmt->execute([$studentId]);
        return $stmt->fetch() ?: throw new RuntimeException("No user $studentId");
    }

    protected function roomId(string $code): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM rooms WHERE code = ?');
        $stmt->execute([$code]);
        return (int) ($stmt->fetchColumn() ?: throw new RuntimeException("No room $code"));
    }

    protected function book(string $studentId, string $room, string $date, string $start, string $end, array $extra = []): int
    {
        return create_booking($this->pdo, $this->user($studentId), $extra + [
            'room_id' => $this->roomId($room),
            'date' => $date,
            'start' => $start,
            'end' => $end,
            'purpose' => 'Test session',
            'agree' => '1',
        ]);
    }

    /** Inserts a booking directly, bypassing the rules (for history and edge cases). */
    protected function insertBooking(string $studentId, string $room, string $date, string $start, string $end, string $status): int
    {
        $this->pdo->prepare(
            'INSERT INTO bookings (room_id, user_id, booking_date, start_time, end_time, purpose, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$this->roomId($room), $this->user($studentId)['id'], $date, "$start:00", "$end:00", 'Fixture', $status]);
        return (int) $this->pdo->lastInsertId();
    }

    protected function bookingStatus(int $bookingId): string
    {
        $stmt = $this->pdo->prepare('SELECT status FROM bookings WHERE id = ?');
        $stmt->execute([$bookingId]);
        return (string) $stmt->fetchColumn();
    }

    protected function expectBookingError(string $fragment, callable $fn): void
    {
        try {
            $fn();
        } catch (BookingError $e) {
            $this->assertStringContainsString($fragment, $e->getMessage());
            return;
        }
        $this->fail("Expected a BookingError containing “{$fragment}”.");
    }
}
