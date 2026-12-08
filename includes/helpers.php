<?php
declare(strict_types=1);

/* ---------- Output & navigation ---------- */

function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

/** Build a relative URL, dropping empty parameters. */
function url(string $page, array $params = []): string
{
    $params = array_filter($params, static fn($v) => $v !== null && $v !== '' && $v !== false);
    return $page . ($params ? '?' . http_build_query($params) : '');
}

/** Only allow redirects back to our own top-level pages. */
function safe_back(?string $target, string $fallback): string
{
    if ($target !== null && preg_match('#^[a-z_]+\.php(\?[A-Za-z0-9_\-=&%.:+]*)?$#', $target)) {
        return $target;
    }
    return $fallback;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = (string) ($_POST['_token'] ?? '');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Your session has expired. Please go back, refresh the page and try again.');
    }
}

/* ---------- Flash messages & old input ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function remember_input(array $data): void
{
    $_SESSION['old'] = $data;
}

function old(string $key, string $default = ''): string
{
    return isset($_SESSION['old'][$key]) ? (string) $_SESSION['old'][$key] : $default;
}

function forget_input(): void
{
    unset($_SESSION['old']);
}

/* ---------- Time ---------- */

/**
 * Single source of "now" for the whole app. Tests freeze it so that
 * time-based rules (check-in window, no-shows, opening hours) are repeatable.
 */
final class Clock
{
    private static ?DateTimeImmutable $frozen = null;

    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('now');
    }

    public static function freeze(string $at): void
    {
        self::$frozen = new DateTimeImmutable($at);
    }

    public static function reset(): void
    {
        self::$frozen = null;
    }
}

function now_dt(): DateTimeImmutable
{
    return Clock::now();
}

function today(): string
{
    return now_dt()->format('Y-m-d');
}

/** "14:30" or "14:30:00" -> 870 */
function minutes_of(string $time): int
{
    [$h, $m] = array_map('intval', explode(':', $time));
    return $h * 60 + $m;
}

/** 870 -> "14:30" */
function hhmm(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

/** "14:30:00" -> "14:30" */
function short_time(string $time): string
{
    return substr($time, 0, 5);
}

/** All bookable boundaries between opening and closing, e.g. 08:00, 08:30 … 22:00 */
function time_slots(): array
{
    $slots = [];
    for ($m = minutes_of(OPEN_TIME); $m <= minutes_of(CLOSE_TIME); $m += SLOT_MINUTES) {
        $slots[] = hhmm($m);
    }
    return $slots;
}

function is_valid_date(string $date): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

function day_label(string $date, bool $withWeekday = false): string
{
    $d = new DateTimeImmutable($date);
    $today = now_dt()->setTime(0, 0);
    $diff = (int) $today->diff($d)->format('%r%a');

    $prefix = match ($diff) {
        0 => 'Today',
        1 => 'Tomorrow',
        -1 => 'Yesterday',
        default => $d->format('D'),
    };
    $suffix = $d->format('M j');
    if ($withWeekday && abs($diff) <= 1) {
        $suffix = $d->format('D, M j');
    }
    if ($d->format('Y') !== $today->format('Y')) {
        $suffix .= ', ' . $d->format('Y');
    }
    return $prefix . ', ' . $suffix;
}

function fmt_duration(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    if ($h && $m) return "{$h}h {$m}m";
    if ($h) return "{$h}h";
    return "{$m}m";
}

/** Suggest the next sensible booking window (used for form defaults). */
function default_window(): array
{
    $now = now_dt();
    $open = minutes_of(OPEN_TIME);
    $close = minutes_of(CLOSE_TIME);
    $current = (int) $now->format('G') * 60 + (int) $now->format('i');

    $start = (int) (ceil($current / SLOT_MINUTES) * SLOT_MINUTES);
    $date = $now->format('Y-m-d');

    if ($start < $open) {
        $start = $open;
    }
    if ($start > $close - 60) {
        $date = $now->modify('+1 day')->format('Y-m-d');
        $start = max($open, 9 * 60);
    }
    $end = min($start + 60, $close);

    return ['date' => $date, 'start' => hhmm($start), 'end' => hhmm($end)];
}

/* ---------- Misc ---------- */

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out ?: '?';
}

function ordinal(int $n): string
{
    if (in_array($n % 100, [11, 12, 13], true)) {
        return $n . 'th';
    }
    return $n . (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');
}
