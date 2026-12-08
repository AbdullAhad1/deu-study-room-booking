<?php
/**
 * Small, reusable view components. Everything returned here is HTML/SVG
 * that has already been escaped where needed.
 */
declare(strict_types=1);

function icon(string $name, int $size = 18, string $class = ''): string
{
    static $paths = [
        'home'      => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
        'calendar'  => '<rect x="3" y="4.5" width="18" height="16.5" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/>',
        'plus-cal'  => '<rect x="3" y="4.5" width="18" height="16.5" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4M12 12.5v5M9.5 15h5"/>',
        'list'      => '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
        'megaphone' => '<path d="M3 10.5v3a1 1 0 0 0 1 1h2.5L12 19V5L6.5 9.5H4a1 1 0 0 0-1 1z"/><path d="M16 9a4.5 4.5 0 0 1 0 6M18.8 6.2a8.5 8.5 0 0 1 0 11.6"/>',
        'settings'  => '<path d="M4 7h9M17 7h3M4 12h3M11 12h9M4 17h11M19 17h1"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="17" r="2"/>',
        'help'      => '<circle cx="12" cy="12" r="9"/><path d="M9.6 9.3a2.5 2.5 0 1 1 3.3 2.5c-.6.3-.9.8-.9 1.5v.5M12 16.8v.2"/>',
        'logout'    => '<path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4M10 16.5 5.5 12 10 7.5M5.5 12H16"/>',
        'users'     => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.7a3.5 3.5 0 0 1 0 6.6M18 14.3A6.5 6.5 0 0 1 21.5 20"/>',
        'user'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'clock'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.2 2"/>',
        'door'      => '<path d="M5 21V4.5A1.5 1.5 0 0 1 6.5 3h11A1.5 1.5 0 0 1 19 4.5V21M3 21h18"/><path d="M15 12h.01"/>',
        'activity'  => '<path d="M3 12h4l3 7 4-14 3 7h4"/>',
        'pin'       => '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
        'search'    => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/>',
        'check'     => '<path d="M5 12.5 10 17.5l9-10.5"/>',
        'alert'     => '<path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9.5v4M12 17v.1"/>',
        'info'      => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.8v.1"/>',
        'monitor'   => '<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M8 20h8M12 16v4"/>',
        'projector' => '<rect x="2.5" y="8" width="19" height="9" rx="2"/><circle cx="15.5" cy="12.5" r="2.5"/><path d="M6 12.5h4M6 17v2M18 17v2"/>',
        'pen'       => '<path d="M4 20h4L19.5 8.5a2.1 2.1 0 0 0-3-3L5 17v3z"/><path d="m14.5 7.5 3 3"/>',
        'chevron'   => '<path d="m9 6 6 6-6 6"/>',
        'x'         => '<path d="M6 6l12 12M18 6 6 18"/>',
        'lift'      => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="m9 9.5 3-3 3 3M9 14.5l3 3 3-3"/>',
        'stairs'    => '<path d="M3 20h5v-5h5v-5h5V5h3"/>',
        'lock'      => '<rect x="4.5" y="10.5" width="15" height="10.5" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/>',
        'bell'      => '<path d="M6 16V11a6 6 0 1 1 12 0v5l1.5 2h-15L6 16z"/><path d="M10 20.5a2 2 0 0 0 4 0"/>',
        'moon'      => '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>',
        'mail'      => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/>',
        'phone'     => '<path d="M5 4h3.5l1.5 4.5-2 1.5a11 11 0 0 0 6 6l1.5-2L20 15.5V19a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
        'shield'    => '<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.3 7.5 9.5 4.3-1.2 7.5-4.9 7.5-9.5V6L12 3z"/><path d="m9 12 2 2 4-4"/>',
        'trash'     => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        'edit'      => '<path d="M4 20h4L19.5 8.5a2.1 2.1 0 0 0-3-3L5 17v3z"/>',
        'plus'      => '<path d="M12 5v14M5 12h14"/>',
        'chart'     => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'refresh'   => '<path d="M20 11a8 8 0 0 0-14.7-4.3M4 4v4h4M4 13a8 8 0 0 0 14.7 4.3M20 20v-4h-4"/>',
    ];

    $body = $paths[$name] ?? $paths['info'];
    $cls = trim('icon ' . $class);
    return '<svg class="' . e($cls) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

function badge(string $label, string $tone = 'neutral'): string
{
    return '<span class="badge badge-' . e($tone) . '">' . e($label) . '</span>';
}

function live_meta(string $live): array
{
    return match ($live) {
        'in_use'   => ['In use', 'red'],
        'awaiting' => ['Reserved now', 'red'],
        'later'    => ['Booked later', 'amber'],
        default    => ['Available', 'green'],
    };
}

/**
 * Top-down sketch of a room: table, chairs, and screen/monitor if fitted.
 * Generated from the room's real capacity and equipment.
 */
function room_thumb(array $room): string
{
    $cap = max(2, min(12, (int) $room['capacity']));
    $perSide = (int) ceil($cap / 2);
    $w = 160; $h = 100;
    $tableW = min(118, 22 + $perSide * 18);
    $tableX = ($w - $tableW) / 2;
    $tableY = 38; $tableH = 26;

    $svg = '<svg class="room-thumb" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Room ' . e($room['code']) . ' layout">';
    $svg .= '<rect class="rt-floor" x="0.5" y="0.5" width="' . ($w - 1) . '" height="' . ($h - 1) . '" rx="6"/>';

    if (!empty($room['has_projector'])) {
        $svg .= '<rect class="rt-screen" x="' . ($w / 2 - 30) . '" y="7" width="60" height="4" rx="2"/>';
    }
    if (!empty($room['has_monitor'])) {
        $svg .= '<rect class="rt-screen" x="7" y="' . ($tableY - 2) . '" width="4" height="' . ($tableH + 4) . '" rx="2"/>';
    }

    $gap = $tableW / $perSide;
    for ($i = 0; $i < $perSide; $i++) {
        $cx = $tableX + $gap * ($i + 0.5) - 6;
        $svg .= '<rect class="rt-chair" x="' . round($cx, 1) . '" y="' . ($tableY - 13) . '" width="12" height="9" rx="2.5"/>';
        if ($i < $cap - $perSide) {
            $svg .= '<rect class="rt-chair" x="' . round($cx, 1) . '" y="' . ($tableY + $tableH + 4) . '" width="12" height="9" rx="2.5"/>';
        }
    }
    $svg .= '<rect class="rt-table" x="' . $tableX . '" y="' . $tableY . '" width="' . $tableW . '" height="' . $tableH . '" rx="4"/>';
    $svg .= '</svg>';
    return $svg;
}

/**
 * Horizontal day timeline from opening to closing time.
 *
 * @param array      $rows      booking rows for one room/day
 * @param int|null   $meId      current user id (their bookings are highlighted)
 * @param array|null $window    ['start' => 'HH:MM', 'end' => 'HH:MM', 'ok' => bool]
 */
function timeline(array $rows, ?int $meId = null, ?array $window = null, bool $showNow = false, bool $labels = true): string
{
    $open = minutes_of(OPEN_TIME);
    $span = minutes_of(CLOSE_TIME) - $open;
    $pct = static fn(int $m): float => round(max(0, min(100, ($m - $open) / $span * 100)), 3);

    $html = '<div class="timeline"><div class="timeline-track">';

    foreach ($rows as $r) {
        $s = minutes_of($r['start_time']);
        $e = minutes_of($r['end_time']);
        $kind = ((int) $r['user_id'] === $meId) ? 'mine' : ($r['status'] === 'completed' ? 'done' : 'taken');
        $title = short_time($r['start_time']) . '–' . short_time($r['end_time']) . ($kind === 'mine' ? ' · your booking' : ' · booked');
        $html .= sprintf(
            '<span class="tl-seg tl-%s" style="left:%s%%;width:%s%%" title="%s"></span>',
            $kind, $pct($s), $pct($e) - $pct($s), e($title)
        );
    }

    if ($window) {
        $s = minutes_of($window['start']);
        $e = minutes_of($window['end']);
        $html .= sprintf(
            '<span class="tl-window%s" style="left:%s%%;width:%s%%"></span>',
            empty($window['ok']) ? ' is-conflict' : '', $pct($s), $pct($e) - $pct($s)
        );
    }

    if ($showNow) {
        $n = now_dt();
        $m = (int) $n->format('G') * 60 + (int) $n->format('i');
        if ($m > $open && $m < $open + $span) {
            $html .= '<span class="tl-now" style="left:' . $pct($m) . '%" title="Now ' . $n->format('H:i') . '"></span>';
        }
    }
    $html .= '</div>';

    if ($labels) {
        $html .= '<div class="timeline-labels">';
        for ($m = $open; $m <= $open + $span; $m += 120) {
            $html .= '<span style="left:' . $pct($m) . '%">' . substr(hhmm($m), 0, 2) . '</span>';
        }
        $html .= '</div>';
    }
    return $html . '</div>';
}

/* ---------------------------------------------------------------------
 * Floor plan
 * ------------------------------------------------------------------- */

/** Fixed architectural slots for the standard floor (viewBox 600 x 360). */
function floor_slots(): array
{
    return [
        1 => [30, 30, 165, 125],
        2 => [200, 30, 165, 125],
        3 => [370, 30, 145, 125],
        4 => [30, 205, 118, 125],
        5 => [153, 205, 118, 125],
        6 => [276, 205, 118, 125],
        7 => [399, 205, 116, 125],
    ];
}

function floor_plan(int $floor, array $rooms, ?int $selectedId): string
{
    $slots = floor_slots();
    $svg = '<svg class="floorplan" viewBox="0 0 600 360" role="group" aria-label="Floor ' . $floor . ' plan">';
    $svg .= '<rect class="fp-shell" x="20" y="20" width="560" height="320" rx="6"/>';
    $svg .= '<rect class="fp-hall" x="30" y="160" width="485" height="40"/>';
    $svg .= '<text class="fp-hall-label" x="272" y="185" text-anchor="middle">Hallway</text>';

    // Vertical core: lift + stairs
    $svg .= '<rect class="fp-core" x="520" y="30" width="50" height="145" rx="3"/>';
    $svg .= '<text class="fp-core-label" x="545" y="106" text-anchor="middle">LIFT</text>';
    $svg .= '<rect class="fp-core" x="520" y="185" width="50" height="145" rx="3"/>';
    for ($y = 195; $y < 325; $y += 13) {
        $svg .= '<path class="fp-stair" d="M526 ' . $y . 'h38"/>';
    }

    if ($floor === 1) {
        $svg .= '<rect class="fp-lobby" x="30" y="30" width="485" height="125" rx="3"/>';
        $svg .= '<text class="fp-lobby-label" x="272" y="88" text-anchor="middle">Lobby · Information Desk</text>';
        $svg .= '<text class="fp-lobby-sub" x="272" y="106" text-anchor="middle">Main entrance</text>';
    }

    foreach ($rooms as $room) {
        $slot = $slots[(int) $room['map_slot']] ?? null;
        if (!$slot) continue;
        [$x, $y, $w, $h] = $slot;
        [$label, $tone] = live_meta($room['live']);
        $selected = (int) $room['id'] === $selectedId;

        [$short, $detail] = match ($room['live']) {
            'in_use'   => ['In use', 'In use until ' . $room['until']],
            'awaiting' => ['Reserved', 'Reserved until ' . $room['until']],
            'later'    => ['Free till ' . $room['next_start'], 'Free until ' . $room['next_start']],
            default    => ['Available', 'Available for the rest of today'],
        };

        $href = url('index.php', ['floor' => $floor, 'room' => $room['id']]) . '#quick-book';
        $svg .= '<a href="' . e($href) . '" class="fp-room fp-' . $tone . ($selected ? ' is-selected' : '') . '" aria-label="Room ' . e($room['code']) . ', ' . e($detail) . '">';
        $svg .= '<title>Room ' . e($room['code']) . ' — ' . e($detail) . ' · ' . (int) $room['capacity'] . ' seats</title>';
        $svg .= sprintf('<rect class="fp-room-box" x="%d" y="%d" width="%d" height="%d" rx="4"/>', $x, $y, $w, $h);
        // door swing toward hallway
        $doorY = $y < 160 ? $y + $h : $y;
        $svg .= sprintf('<path class="fp-door" d="M%d %dh18"/>', $x + $w - 30, $doorY);
        $svg .= sprintf('<text class="fp-code" x="%d" y="%d">%s</text>', $x + 12, $y + 26, e($room['code']));
        $svg .= sprintf('<text class="fp-cap" x="%d" y="%d">%d seats</text>', $x + 12, $y + 44, (int) $room['capacity']);
        $svg .= sprintf('<circle class="fp-dot" cx="%d" cy="%d" r="4"/>', $x + 16, $y + $h - 18);
        $svg .= sprintf('<text class="fp-status" x="%d" y="%d">%s</text>', $x + 26, $y + $h - 14, e($short));
        if ($room['until']) {
            $svg .= sprintf('<text class="fp-cap" x="%d" y="%d">until %s</text>', $x + 12, $y + 60, e($room['until']));
        }
        $svg .= '</a>';
    }

    return $svg . '</svg>';
}

/** Elevation drawing of the building; each floor band links to its plan. */
function building_elevation(int $activeFloor, array $freeByFloor): string
{
    $floors = FLOORS;
    $bandH = 46;
    $top = 46;
    $bodyH = $bandH * count($floors);
    $svg = '<svg class="building" viewBox="20 0 196 ' . ($top + $bodyH + 34) . '" role="navigation" aria-label="Choose a floor">';
    $svg .= '<rect class="bd-roof" x="40" y="' . ($top - 12) . '" width="120" height="12" rx="2"/>';
    $svg .= '<rect class="bd-mast" x="128" y="' . ($top - 26) . '" width="14" height="14" rx="1"/>';

    foreach (array_reverse($floors) as $i => $f) {
        $y = $top + $i * $bandH;
        $active = $f === $activeFloor;
        $svg .= '<a href="' . e(url('index.php', ['floor' => $f])) . '" class="bd-floor' . ($active ? ' is-active' : '') . '" aria-label="Floor ' . $f . '"' . ($active ? ' aria-current="true"' : '') . '>';
        $svg .= '<rect class="bd-band" x="34" y="' . $y . '" width="132" height="' . $bandH . '"/>';
        for ($wx = 0; $wx < 5; $wx++) {
            if ($f === 1 && $wx === 2) {
                $svg .= '<rect class="bd-door" x="' . (44 + $wx * 24) . '" y="' . ($y + 14) . '" width="16" height="' . ($bandH - 14) . '" rx="1"/>';
                continue;
            }
            $svg .= '<rect class="bd-win" x="' . (44 + $wx * 24) . '" y="' . ($y + 12) . '" width="16" height="20" rx="1.5"/>';
        }
        $svg .= '<text class="bd-label" x="178" y="' . ($y + 22) . '">' . $f . 'F</text>';
        $svg .= '<text class="bd-free" x="178" y="' . ($y + 36) . '">' . (int) ($freeByFloor[$f] ?? 0) . ' free</text>';
        $svg .= '</a>';
    }
    $ground = $top + $bodyH;
    $svg .= '<path class="bd-ground" d="M8 ' . $ground . 'H212"/>';
    $svg .= '<text class="bd-name" x="100" y="' . ($ground + 22) . '" text-anchor="middle">' . e(BUILDING_NAME) . '</text>';
    return $svg . '</svg>';
}

function time_select(string $name, string $selected, array $options = [], string $extra = ''): string
{
    $options = $options ?: time_slots();
    $html = '<select name="' . e($name) . '" ' . $extra . '>';
    foreach ($options as $t) {
        $html .= '<option value="' . e($t) . '"' . ($t === $selected ? ' selected' : '') . '>' . e($t) . '</option>';
    }
    return $html . '</select>';
}

function equipment_list(array $room): string
{
    $items = ['<li>' . icon('users', 15) . (int) $room['capacity'] . ' seats</li>'];
    if (!empty($room['has_projector'])) $items[] = '<li>' . icon('projector', 15) . 'Projector</li>';
    if (!empty($room['has_monitor']))   $items[] = '<li>' . icon('monitor', 15) . 'Monitor</li>';
    if (!empty($room['has_whiteboard'])) $items[] = '<li>' . icon('pen', 15) . 'Whiteboard</li>';
    return '<ul class="equipment">' . implode('', $items) . '</ul>';
}
