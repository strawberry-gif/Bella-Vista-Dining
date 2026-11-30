<?php


require_once __DIR__ . '/functions.php';


function floor_iso_kind(string $type): string {
    $t = strtolower($type);
    if (strpos($t, 'vip') !== false)    return 'vip';
    if (strpos($t, 'family') !== false) return 'family';
    return 'standard';
}


function floor_iso_dims(string $kind, int $seats): array {
    if ($kind === 'vip')    return [0.10, 0.10];
    if ($kind === 'family') return [0.07 + ceil(min($seats, 12) / 2) * 0.016, 0.07];
    $side = 0.05 + min($seats, 8) * 0.007;
    return [$side, $side];
}


function floor_iso_chairs(int $seats, float $w, float $d): array {
    $seats  = max(1, min($seats, 24));
    $chairs = [];
    if ($w > $d + 0.0001) {
        $top = (int) ceil($seats / 2);
        $bot = (int) floor($seats / 2);
        for ($k = 0; $k < $top; $k++) $chairs[] = ['n', (($k + 0.5) / $top) * 100];
        for ($k = 0; $k < $bot; $k++) $chairs[] = ['s', (($k + 0.5) / $bot) * 100];
    } elseif ($seats <= 4) {
        foreach (array_slice(['n', 's', 'w', 'e'], 0, $seats) as $side) $chairs[] = [$side, 50];
    } else {
        $base  = intdiv($seats, 4);
        $extra = $seats % 4;
        foreach (['n', 's', 'w', 'e'] as $si => $side) {
            $n = $base + ($si < $extra ? 1 : 0);
            for ($k = 0; $k < $n; $k++) $chairs[] = [$side, (($k + 0.5) / $n) * 100];
        }
    }
    return $chairs;
}


function floor_iso_position(array $t): array {
    $x  = (float) ($t['position_x'] ?? 0);
    $y  = (float) ($t['position_y'] ?? 0);
    $id = (int) ($t['id'] ?? 0);
    if ($x <= 0 && $y <= 0) {
        $x = 10 + (($id * 17) % 80);
        $y = 10 + (($id * 23) % 80);
    }
    $x = max(0, min(100, $x));
    $y = max(0, min(100, $y));
    return [12 + $x * 0.72, 26 + $y * 0.66];
}


function floor_iso_layout_hash(array $tables): string {
    $parts = [];
    foreach ($tables as $t) {
        $parts[] = (int) $t['id'] . '|' . $t['table_number'] . '|' . $t['table_type'] . '|' . (int) $t['capacity']
                 . '|' . number_format((float) $t['position_x'], 2, '.', '') . '|' . number_format((float) $t['position_y'], 2, '.', '');
    }
    sort($parts);
    return substr(md5(implode(';', $parts)), 0, 12);
}

function floor_iso_css_link(string $base = ''): string {
    $file = __DIR__ . '/../assets/css/floor-iso.css';
    $ver  = @filemtime($file) ?: '1';
    return '<link rel="stylesheet" href="' . e($base) . 'assets/css/floor-iso.css?v=' . e((string) $ver) . '">';
}


function floor_iso_scenery_html(): string {
    $deco = static function (string $cls, float $x, float $y, float $w, float $h, float $z, float $lift = 0): string {
        $s = sprintf('left:%.2F%%;top:%.2F%%;width:%.2F%%;height:%.2F%%;--h:calc(var(--s) * %.3F);', $x, $y, $w, $h, $z);
        if ($lift > 0) $s .= sprintf('transform:translateZ(calc(var(--s) * %.3F));', $lift);
        return '<span class="fx-box fx-deco ' . $cls . '" aria-hidden="true" style="' . $s . '"><b class="t"></b><b class="f"></b><b class="l"></b></span>';
    };

    $h  = '<span class="fx-box fx-floor"><b class="t"></b><b class="f"></b><b class="l"></b></span>';
    $h .= '<span class="fx-wall fx-wall--a" aria-hidden="true"></span>';
    $h .= '<span class="fx-wall fx-wall--b" aria-hidden="true"></span>';
    $h .= '<span class="fx-zone fx-zone--rug"     aria-hidden="true" style="left:9%;top:24%;width:78%;height:72%"></span>';
    $h .= '<span class="fx-zone fx-zone--kitchen" aria-hidden="true" style="left:2%;top:1%;width:38%;height:17%"></span>';
    $h .= '<span class="fx-zone fx-zone--mat"     aria-hidden="true" style="left:0;top:76%;width:7%;height:12%"></span>';

    $h .= $deco('fx-steel',    4,   2,   34, 5,   0.045);
    $h .= $deco('fx-dark',     10,  2.6, 9,  3.8, 0.012, 0.045);
    $h .= $deco('fx-dark',     25,  2.6, 6,  3.8, 0.012, 0.045);
    $h .= $deco('fx-steel',    10,  11,  22, 3.6, 0.040);
    $h .= $deco('fx-bar',      46,  3,   38, 6,   0.050);
    $h .= $deco('fx-bar-dark', 46,  0.5, 38, 2,   0.090);
    $h .= $deco('fx-stone',    86,  14,  13, 30,  0.100);
    for ($k = 0; $k < 6; $k++) {
        $h .= $deco($k % 2 ? 'fx-bottle-b' : 'fx-bottle-a', 48 + $k * 6, 0.9, 1.4, 1.4, 0.030, 0.090);
    }
    foreach ([50, 57, 64, 71, 78] as $sx) {
        $h .= $deco('fx-stool', $sx, 11, 2.6, 2.6, 0.034);
    }
    foreach ([[42.5, 6], [3.5, 40], [95, 56], [94, 92], [3.5, 94]] as $pl) {
        $h .= $deco('fx-pot',  $pl[0] - 1.2, $pl[1] - 1.2, 2.4, 2.4, 0.020);
        $h .= $deco('fx-leaf', $pl[0] - 2.2, $pl[1] - 2.2, 4.4, 4.4, 0.055, 0.020);
    }

    $h .= '<span class="fx-tag" aria-hidden="true" style="left:21%;top:8%;--z:.085"><em>KITCHEN</em></span>';
    $h .= '<span class="fx-tag" aria-hidden="true" style="left:65%;top:6%;--z:.14"><em>BAR</em></span>';
    $h .= '<span class="fx-tag" aria-hidden="true" style="left:92.5%;top:29%;--z:.125"><em>WC</em></span>';
    $h .= '<span class="fx-tag" aria-hidden="true" style="left:4%;top:82%;--z:.05"><em>ENTRANCE</em></span>';
    return $h;
}


function floor_iso_table_html(array $tb, int $index, string $mode = 'view'): string {
    $id     = (int) $tb['id'];
    $number = (string) $tb['table_number'];
    $type   = (string) $tb['table_type'];
    $seats  = max(1, (int) $tb['capacity']);
    $kind   = floor_iso_kind($type);
    [$w, $d] = floor_iso_dims($kind, $seats);
    [$x, $y] = floor_iso_position($tb);
    $status = (string) ($tb['status'] ?? '');
    if (!in_array($status, ['available', 'pending_approval', 'reserved', 'occupied', 'cleaning'], true)) $status = '';

    $cls = 'fx-t fx-t--' . $kind;
    if ($status !== '')              $cls .= ' is-' . $status;
    if (!empty($tb['selected']))     $cls .= ' is-selected';
    if (!empty($tb['locked']))       $cls .= ' is-locked';
    if (!empty($tb['small']))        $cls .= ' is-small';

    $style = sprintf('left:%.2F%%;top:%.2F%%;--w:calc(var(--s) * %.4F);--d:calc(var(--s) * %.4F);--i:%d;', $x, $y, $w, $d, $index);

    $labels = ['available' => 'Available', 'pending_approval' => 'Pending approval', 'reserved' => 'Reserved', 'occupied' => 'Occupied', 'cleaning' => 'Clean-up'];
    $aria   = 'Table ' . $number . ', ' . $type . ', seats ' . $seats . ($status !== '' ? ', ' . $labels[$status] : '') . (string) ($tb['aria_extra'] ?? '');

    $attrs  = ' data-table-id="' . $id . '" data-table-number="' . e($number) . '" data-table-type="' . e($type) . '"'
            . ' data-table-capacity="' . $seats . '" data-status="' . e($status) . '"';
    foreach ((array) ($tb['attrs'] ?? []) as $k => $v) {
        $attrs .= ' data-' . e((string) $k) . '="' . e((string) $v) . '"';
    }
    if (!empty($tb['title'])) $attrs .= ' title="' . e((string) $tb['title']) . '"';

    $chairHtml = '';
    foreach (floor_iso_chairs($seats, $w, $d) as [$side, $p]) {
        $pos = sprintf('%.1F', $p);
        switch ($side) {
            case 'n': $cs = "left:calc({$pos}% - var(--c) / 2);top:calc(-1 * (var(--c) + var(--g)));"; break;
            case 's': $cs = "left:calc({$pos}% - var(--c) / 2);top:calc(100% + var(--g));"; break;
            case 'w': $cs = "left:calc(-1 * (var(--c) + var(--g)));top:calc({$pos}% - var(--c) / 2);"; break;
            default:  $cs = "left:calc(100% + var(--g));top:calc({$pos}% - var(--c) / 2);"; break;
        }
        $chairHtml .= '<span class="fx-box fx-chair fx-chair--' . $side . '" style="' . $cs . '">'
                    . '<b class="t"></b><b class="f"></b><b class="l"></b>'
                    . '<span class="fx-box fx-back"><b class="t"></b><b class="f"></b><b class="l"></b></span></span>';
    }

    $inner = '<span class="fx-shadow"></span><span class="fx-ring"></span>' . $chairHtml
           . '<span class="fx-box fx-tbl"><b class="t"></b><b class="f"></b><b class="l"></b></span>'
           . '<span class="fx-box fx-candle"><b class="t"></b><b class="f"></b><b class="l"></b></span>'
           . '<span class="fx-badge"><em>' . e($number) . '</em></span>'
           . '<span class="fx-req" hidden><em></em></span>';

    if ($mode === 'select') {
        $radio = '<input type="radio" class="fx-radio" name="table_id" value="' . $id . '"'
               . (!empty($tb['disabled']) ? ' disabled' : '') . (!empty($tb['checked']) ? ' checked' : '') . ' required>';
        return '<label class="' . $cls . '" style="' . $style . '"' . $attrs . ' aria-label="' . e($aria) . '">' . $radio . $inner . '</label>';
    }

    return '<div class="' . $cls . '" role="button" tabindex="0" style="' . $style . '"' . $attrs
         . ' aria-label="' . e($aria) . '" aria-pressed="false">' . $inner . '</div>';
}


function floor_iso_stage_html(array $tables, array $o = []): string {
    $mode  = ($o['mode'] ?? 'view') === 'select' ? 'select' : 'view';
    $id    = (string) ($o['id'] ?? 'bv-fx');
    $label = (string) ($o['label'] ?? 'Isometric floor plan of the restaurant');

    $h  = '<div class="fx" id="' . e($id) . '" data-layout="' . e(floor_iso_layout_hash($tables)) . '">';
    $h .= '<div class="fx__viewport" role="group" aria-label="' . e($label) . '">';
    $h .= '<div class="fx__stage">';
    $h .= floor_iso_scenery_html();
    foreach (array_values($tables) as $i => $tb) {
        $h .= floor_iso_table_html($tb, $i, $mode);
    }
    $h .= '</div></div></div>';
    return $h;
}


function floor_iso_legend_html(array $items = ['available', 'pending_approval', 'reserved', 'occupied', 'cleaning']): string {
    $labels = ['available' => 'Available', 'pending_approval' => 'Pending approval', 'reserved' => 'Reserved', 'occupied' => 'Occupied', 'cleaning' => 'Clean-up',
               'selected' => 'Selected', 'small' => 'Too small for your party', 'request' => 'Guest request'];
    $h = '<ul class="fx-legend" aria-label="Legend">';
    foreach ($items as $k) {
        if (isset($labels[$k])) $h .= '<li class="is-' . e($k) . '">' . e($labels[$k]) . '</li>';
    }
    return $h . '</ul>';
}
