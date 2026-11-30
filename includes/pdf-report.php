<?php


if (!function_exists('pdf_safe_text')) {
    
    function pdf_safe_text(string $s): string {
        $map = [
            '₱' => 'PHP ', '–' => '-', '—' => '-', '·' => '-', '…' => '...',
            '“' => '"', '”' => '"', '‘' => "'", '’' => "'", '×' => 'x',
            'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a', 'í' => 'i', 'ó' => 'o',
            'ú' => 'u', 'ñ' => 'n', 'Ñ' => 'N', 'ü' => 'u', 'ö' => 'o', 'ä' => 'a',
        ];
        $s = strtr($s, $map);
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $s);
            if ($converted !== false) {
                return $converted;
            }
        }
        return preg_replace('/[^\x20-\x7E]/', '?', $s) ?? $s;
    }
}

if (!function_exists('pdf_escape')) {
    
    function pdf_escape(string $s): string {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\(', '\)', ' ', ' '], $s);
    }
}

if (!function_exists('pdf_text')) {
    
    function pdf_text(float $x, float $y, string $font, float $size, string $text, string $rgb = '0 0 0'): string {
        $text = pdf_escape(pdf_safe_text($text));
        return "BT {$rgb} rg /{$font} {$size} Tf " . round($x, 2) . ' ' . round($y, 2) . " Td ({$text}) Tj ET\n";
    }
}


function pdf_widths(bool $bold): array {
    static $reg = null, $bld = null;
    if ($reg === null) {
        $reg = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,
                556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,
                1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,
                667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,
                333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,
                556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
        $bld = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,
                556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,
                975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,
                667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,
                333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,
                611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];
    }
    return $bold ? $bld : $reg;
}


function pdf_text_width(string $text, float $size, bool $bold = false): float {
    $w = pdf_widths($bold);
    $sum = 0;
    $n = strlen($text);
    for ($i = 0; $i < $n; $i++) {
        $c = ord($text[$i]);
        $sum += ($c >= 32 && $c <= 126) ? $w[$c - 32] : 556;
    }
    return $sum * $size / 1000.0;
}


function pdf_fit(string $text, float $size, float $maxW, bool $bold = false): string {
    $t = pdf_safe_text($text);
    if (pdf_text_width($t, $size, $bold) <= $maxW) {
        return $t;
    }
    while ($t !== '' && pdf_text_width($t . '..', $size, $bold) > $maxW) {
        $t = substr($t, 0, -1);
    }
    return rtrim($t) . '..';
}


function pdf_text_right(float $xRight, float $y, string $font, float $size, string $text, string $rgb = '0 0 0'): string {
    $safe = pdf_safe_text($text);
    return pdf_text($xRight - pdf_text_width($safe, $size, $font === 'F2'), $y, $font, $size, $safe, $rgb);
}


function pdf_rect(float $x, float $y, float $w, float $h, string $rgb): string {
    return "{$rgb} rg " . round($x, 2) . ' ' . round($y, 2) . ' ' . round($w, 2) . ' ' . round($h, 2) . " re f\n";
}


function pdf_jpeg_info(string $data): ?array {
    if (strlen($data) < 4 || substr($data, 0, 2) !== "\xFF\xD8") {
        return null;
    }
    $pos = 2;
    $len = strlen($data);
    while ($pos + 9 < $len) {
        if ($data[$pos] !== "\xFF") { $pos++; continue; }
        $marker = ord($data[$pos + 1]);
        if ($marker === 0xD8 || ($marker >= 0xD0 && $marker <= 0xD7) || $marker === 0x01) { $pos += 2; continue; }
        $segLen = (ord($data[$pos + 2]) << 8) | ord($data[$pos + 3]);
        if (in_array($marker, [0xC0, 0xC1, 0xC2], true)) {
            $h = (ord($data[$pos + 5]) << 8) | ord($data[$pos + 6]);
            $w = (ord($data[$pos + 7]) << 8) | ord($data[$pos + 8]);
            $comps = ord($data[$pos + 9]);
            return $comps === 3 ? ['w' => $w, 'h' => $h] : null;
        }
        $pos += 2 + $segLen;
    }
    return null;
}


function bv_pdf_report(array $opts): void {
    $brand     = (string) ($opts['brand'] ?? 'Bella Vista');
    $title     = (string) ($opts['title'] ?? 'Reservation report');
    $period    = (string) ($opts['period'] ?? '');
    $printedBy = (string) ($opts['printed_by'] ?? '');
    $address   = (string) ($opts['address'] ?? '');
    $phone     = (string) ($opts['phone'] ?? '');
    $summary   = (array)  ($opts['summary'] ?? []);
    $rows      = (array)  ($opts['rows'] ?? []);
    $statuses  = (array)  ($opts['status_labels'] ?? []);

    
    $logoData = null;
    $logoInfo = null;
    $logoPath = (string) ($opts['logo'] ?? (__DIR__ . '/../assets/img/pdf-logo.jpg'));
    if ($logoPath !== '' && is_readable($logoPath)) {
        $raw  = @file_get_contents($logoPath);
        $info = is_string($raw) ? pdf_jpeg_info($raw) : null;
        if ($info) { $logoData = $raw; $logoInfo = $info; }
    }

    $W = 595.0; $H = 842.0; $M = 36.0;
    $ink   = '0.11 0.14 0.16';
    $muted = '0.40 0.44 0.46';
    $gold  = '0.70 0.53 0.20';
    $wine  = '0.25 0.08 0.12';   
    $rule  = '0.86 0.87 0.88';

    
    $cols = [['#', 30.0], ['DATE', 58.0], ['TIME', 82.0], ['TABLE', 70.0], ['GUESTS', 34.0], ['STATUS', 62.0], ['FEE', 60.0], ['CUSTOMER', 127.0]];
    $rowH = 28.0;
    $headH = 20.0;

    $chip = [   
        'pending'    => '0.80 0.58 0.10',
        'confirmed'  => '0.18 0.42 0.74',
        'checked_in' => '0.10 0.55 0.55',
        'completed'  => '0.20 0.56 0.30',
        'cancelled'  => '0.50 0.53 0.55',
        'rejected'   => '0.70 0.22 0.22',
        'no_show'    => '0.82 0.45 0.12',
    ];
    $accent = [ 
        'Confirmed' => '0.18 0.42 0.74', 'Checked in' => '0.10 0.55 0.55', 'Completed' => '0.20 0.56 0.30',
        'Cancelled' => '0.50 0.53 0.55', 'No-show' => '0.82 0.45 0.12', 'Rejected' => '0.70 0.22 0.22', 'Pending' => '0.80 0.58 0.10',
    ];

    $firstTableTop = $H - 262.0;
    $nextTableTop  = $H - 84.0;
    $bottom        = 52.0;
    $firstCap = max(1, (int) floor(($firstTableTop - $headH - $bottom) / $rowH));
    $nextCap  = max(1, (int) floor(($nextTableTop  - $headH - $bottom) / $rowH));

    $chunks = [];
    if ($rows) {
        $chunks[] = array_slice($rows, 0, $firstCap);
        $rest = array_slice($rows, $firstCap);
        foreach (array_chunk($rest, $nextCap) as $c) { $chunks[] = $c; }
    } else {
        $chunks[] = [];
    }
    $total = count($chunks);

    $pages = [];
    foreach ($chunks as $pi => $chunk) {
        $ops = '';
        $pageNo = $pi + 1;

        if ($pi === 0) {
            
            $logoSize = 46.0;
            $textX = $M;
            if ($logoData) {
                $ops .= "q {$logoSize} 0 0 {$logoSize} {$M} " . ($H - 36 - $logoSize) . " cm /Im1 Do Q\n";
                $textX = $M + $logoSize + 12;
            }
            $ops .= pdf_text($textX, $H - 55, 'F2', 21, $brand, $ink);
            $ops .= pdf_text($textX, $H - 70, 'F1', 8, 'RESTAURANT RESERVATION AND DINING REPORT', $gold);
            if ($address !== '' || $phone !== '') {
                $ops .= pdf_text($textX, $H - 83, 'F1', 8, pdf_fit($address . ($address !== '' && $phone !== '' ? '   |   ' : '') . $phone, 8, 330), $muted);
            }
            $ops .= pdf_text_right($W - $M, $H - 48, 'F1', 8, 'Printed: ' . date('M j, Y g:i A'), $muted);
            $ops .= pdf_text_right($W - $M, $H - 61, 'F1', 8, 'By: ' . pdf_fit($printedBy, 8, 150), $muted);
            $ops .= pdf_rect($M, $H - 100, $W - 2 * $M, 1.6, $gold);

            $ops .= pdf_text($M, $H - 126, 'F2', 17, $title, $wine);
            if ($period !== '') {
                $ops .= pdf_text($M, $H - 142, 'F1', 9.5, 'Period: ' . $period, $muted);
            }

            
            $gap = 8.0;
            $cellW = ($W - 2 * $M - 3 * $gap) / 4.0;
            $cellH = 40.0;
            $top = $H - 158.0;
            $i = 0;
            foreach (array_slice($summary, 0, 8, true) as $label => $value) {
                $cx = $M + ($i % 4) * ($cellW + $gap);
                $cy = $top - intdiv($i, 4) * ($cellH + $gap);
                $ops .= pdf_rect($cx, $cy - $cellH, $cellW, $cellH, '0.965 0.968 0.972');
                $ops .= pdf_rect($cx, $cy - $cellH, 3, $cellH, $accent[$label] ?? $gold);
                $ops .= pdf_text($cx + 11, $cy - 15, 'F1', 7.5, strtoupper((string) $label), $muted);
                $ops .= pdf_text($cx + 11, $cy - 33, 'F2', 15, (string) $value, $ink);
                $i++;
            }
            $tableTop = $firstTableTop;
        } else {
            
            $textX = $M;
            if ($logoData) {
                $ops .= "q 26 0 0 26 {$M} " . ($H - 28 - 26) . " cm /Im1 Do Q\n";
                $textX = $M + 26 + 9;
            }
            $ops .= pdf_text($textX, $H - 42, 'F2', 12, $brand, $ink);
            $ops .= pdf_text($textX, $H - 53, 'F1', 7.5, $title . ($period !== '' ? '  |  ' . $period : ''), $muted);
            $ops .= pdf_text_right($W - $M, $H - 42, 'F1', 8, "Page {$pageNo} of {$total}", $muted);
            $ops .= pdf_rect($M, $H - 64, $W - 2 * $M, 1.2, $gold);
            $tableTop = $nextTableTop;
        }

        
        $ops .= pdf_rect($M, $tableTop - $headH, $W - 2 * $M, $headH, $wine);
        $x = $M;
        foreach ($cols as $c) {
            $ops .= pdf_text($x + 6, $tableTop - 13, 'F2', 7, $c[0], '1 1 1');
            $x += $c[1];
        }

        
        $y = $tableTop - $headH;     
        foreach ($chunk as $n => $r) {
            if (($n % 2) === 1) {
                $ops .= pdf_rect($M, $y - $rowH, $W - 2 * $M, $rowH, '0.972 0.975 0.978');
            }
            $ops .= pdf_rect($M, $y - $rowH, $W - 2 * $M, 0.4, $rule);

            $status = (string) ($r['status'] ?? '');
            $dateTs = strtotime((string) ($r['reservation_date'] ?? 'now'));
            $time   = date('g:i A', strtotime((string) ($r['reservation_time'] ?? '00:00:00')))
                    . ' - ' . date('g:i A', strtotime((string) ($r['reservation_end'] ?? '00:00:00')));
            $type   = ucfirst((string) ($r['table_type'] ?? ''));
            $seats  = (int) ($r['table_capacity'] ?? 0);

            $cells = [
                ['#' . (int) ($r['id'] ?? 0), 'F2'],
                [date('M j, Y', $dateTs), 'F1'],
                [$time, 'F1'],
                [(string) ($r['table_number'] ?? ''), 'F2'],
                [(string) ($r['guest_count'] ?? ''), 'F1'],
                null,   
                ['PHP ' . number_format((float) ($r['reservation_fee'] ?? 0), 2), 'F1'],
                [(string) ($r['customer_name'] ?? ''), 'F2'],
            ];
            $sub = [
                null,
                date('l', $dateTs),
                null,
                trim($type . ($seats > 0 ? ', ' . $seats . ' seats' : ''), ', '),
                null, null, null,
                (string) ($r['customer_email'] ?? ''),
            ];

            $x = $M;
            foreach ($cols as $ci => $c) {
                $cw = $c[1] - 8;
                $line1Y = $y - 12;
                $line2Y = $y - 22;
                if ($ci === 5) {
                    $label = pdf_safe_text((string) ($statuses[$status] ?? $status));
                    $tw = pdf_text_width($label, 6.8, true) + 10;
                    $ops .= pdf_rect($x + 6, $y - 19, $tw, 12, $chip[$status] ?? '0.5 0.5 0.5');
                    $ops .= pdf_text($x + 11, $y - 15.2, 'F2', 6.8, $label, '1 1 1');
                } else {
                    $bold = $cells[$ci][1] === 'F2';
                    $single = ($sub[$ci] === null);
                    $ops .= pdf_text($x + 6, $single ? $y - 17 : $line1Y, $cells[$ci][1], 8, pdf_fit($cells[$ci][0], 8, $cw, $bold), $ink);
                    if (!$single && $sub[$ci] !== '') {
                        $ops .= pdf_text($x + 6, $line2Y, 'F1', 6.8, pdf_fit($sub[$ci], 6.8, $cw), $muted);
                    }
                }
                $x += $c[1];
            }
            $y -= $rowH;
        }

        if (empty($chunk)) {
            $ops .= pdf_rect($M, $y - 56, $W - 2 * $M, 56, '0.972 0.975 0.978');
            $ops .= pdf_text($M + 16, $y - 30, 'F2', 10, 'No reservations match these filters.', $ink);
            $ops .= pdf_text($M + 16, $y - 44, 'F1', 8, 'Try a wider date range or choose "All statuses".', $muted);
        }

        
        $ops .= pdf_rect($M, 40, $W - 2 * $M, 0.6, $rule);
        $ops .= pdf_text_right($W - $M, 28, 'F1', 7.5, "Page {$pageNo} of {$total}", '0.45 0.48 0.50');

        $pages[] = $ops;
    }

    
    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';
    $objNum = 5;

    $xobj = '';
    if ($logoData) {
        $imgObj = ++$objNum;
        $objects[$imgObj] = '<< /Type /XObject /Subtype /Image /Width ' . $logoInfo['w'] . ' /Height ' . $logoInfo['h']
            . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($logoData) . " >>\nstream\n"
            . $logoData . "\nendstream";
        $xobj = ' /XObject << /Im1 ' . $imgObj . ' 0 R >>';
    }

    $infoObj = ++$objNum;
    $objects[$infoObj] = '<< /Title (' . pdf_escape(pdf_safe_text($brand . ' - ' . $title)) . ') /Producer (' . pdf_escape(pdf_safe_text($brand)) . ') >>';

    $kids = [];
    foreach ($pages as $stream) {
        $pageObj    = ++$objNum;
        $contentObj = ++$objNum;
        $kids[]     = $pageObj;
        $objects[$pageObj] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842]'
            . ' /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >>' . $xobj . ' >>'
            . ' /Contents ' . $contentObj . ' 0 R >>';
        $objects[$contentObj] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream';
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', array_map(static function ($k) { return $k . ' 0 R'; }, $kids)) . '] /Count ' . count($kids) . ' >>';

    ksort($objects);

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objects as $num => $body) {
        $offsets[$num] = strlen($pdf);
        $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
    }

    $xrefPos = strlen($pdf);
    $maxObj  = max(array_keys($objects));
    $pdf .= "xref\n0 " . ($maxObj + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= $maxObj; $i++) {
        $pdf .= isset($offsets[$i])
            ? sprintf("%010d 00000 n \n", $offsets[$i])
            : "0000000000 65535 f \n";
    }
    $pdf .= "trailer\n<< /Size " . ($maxObj + 1) . " /Root 1 0 R /Info " . $infoObj . " 0 R >>\nstartxref\n" . $xrefPos . "\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($opts['filename'] ?? 'report.pdf')) . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, max-age=0, must-revalidate');
    echo $pdf;
    exit;
}
