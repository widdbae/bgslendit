<?php
/**
 * Generator SVG Barcode (Code 128B) dan QR Code (ISO/IEC 18004) 100% offline.
 */

/**
 * Menghasilkan SVG Barcode Code 128B yang tajam untuk dicetak dan dipindai scanner.
 */
function render_code128_svg(string $text, int $height = 46, float $bar_width = 1.6): string
{
    // Tabel pola 6 elemen (Bar, Space, Bar, Space, Bar, Space) untuk Code 128 nilai 0..105
    static $patterns = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232',
    ];
    $stop_pattern = '2331112';

    // Filter ke ASCII printable (32..126) untuk Code 128B
    $clean = '';
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        $ord = ord($text[$i]);
        if ($ord >= 32 && $ord <= 126) {
            $clean .= $text[$i];
        }
    }
    if ($clean === '') {
        $clean = 'N/A';
    }

    $codes = [104]; // Start B
    $checksum = 104;
    $clen = strlen($clean);
    for ($i = 0; $i < $clen; $i++) {
        $val = ord($clean[$i]) - 32;
        $codes[] = $val;
        $checksum += ($i + 1) * $val;
    }
    $codes[] = $checksum % 103;

    $quiet = 10; // Quiet zone 10 modul kiri & kanan
    $x = $quiet;
    $rects = '';

    foreach ($codes as $code) {
        $pat = $patterns[$code];
        for ($j = 0; $j < 6; $j++) {
            $w = (int)$pat[$j];
            if ($j % 2 === 0) {
                $rx = round($x * $bar_width, 2);
                $rw = round($w * $bar_width, 2);
                $rects .= "<rect x=\"{$rx}\" y=\"0\" width=\"{$rw}\" height=\"{$height}\"/>";
            }
            $x += $w;
        }
    }

    for ($j = 0; $j < 7; $j++) {
        $w = (int)$stop_pattern[$j];
        if ($j % 2 === 0) {
            $rx = round($x * $bar_width, 2);
            $rw = round($w * $bar_width, 2);
            $rects .= "<rect x=\"{$rx}\" y=\"0\" width=\"{$rw}\" height=\"{$height}\"/>";
        }
        $x += $w;
    }

    $total_width = round(($x + $quiet) * $bar_width, 2);

    return sprintf(
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %s %d" width="100%%" height="%d" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Barcode %s" style="display:block;max-width:100%%;background:#fff;"><g fill="#000">%s</g></svg>',
        $total_width,
        $height,
        $height,
        htmlspecialchars($clean, ENT_QUOTES, 'UTF-8'),
        $rects
    );
}

/**
 * Menghasilkan SVG QR Code (ISO/IEC 18004, Byte Mode, Error Correction M, Versi 1..6) 100% offline.
 */
function render_qrcode_svg(string $text, int $size = 84): string
{
    if ($text === '') {
        $text = 'N/A';
    }

    // Tabel kapasitas & blok RS untuk EC Level M (versi 1..6)
    // [version => [dim, max_bytes, blocks, data_per_block, ec_per_block, align_coords]]
    $specs = [
        1 => [21, 14,  1, 16, 10, []],
        2 => [25, 26,  1, 28, 16, [6, 18]],
        3 => [29, 42,  1, 44, 26, [6, 22]],
        4 => [33, 62,  2, 32, 18, [6, 26]],
        5 => [37, 84,  2, 43, 24, [6, 30]],
        6 => [41, 106, 4, 27, 16, [6, 34]],
    ];

    $raw_len = strlen($text);
    if ($raw_len > 106) {
        $text = substr($text, 0, 106);
        $raw_len = 106;
    }

    $version = 1;
    foreach ($specs as $v => $sp) {
        if ($raw_len <= $sp[1]) {
            $version = $v;
            break;
        }
    }

    [$dim, , $num_blocks, $data_per_block, $ec_per_block, $align_coords] = $specs[$version];
    $total_data_codewords = $num_blocks * $data_per_block;

    // 1. Encode bitstream (Mode 0100 + 8-bit count + bytes + terminator + padding)
    $bits = '0100' . str_pad(decbin($raw_len), 8, '0', STR_PAD_LEFT);
    for ($i = 0; $i < $raw_len; $i++) {
        $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
    }

    $max_data_bits = $total_data_codewords * 8;
    $term_len = min(4, $max_data_bits - strlen($bits));
    $bits .= str_repeat('0', $term_len);
    if (strlen($bits) % 8 !== 0) {
        $bits .= str_repeat('0', 8 - (strlen($bits) % 8));
    }

    $data_cw = [];
    for ($i = 0; $i < strlen($bits); $i += 8) {
        $data_cw[] = bindec(substr($bits, $i, 8));
    }
    $pad_bytes = [0xEC, 0x11];
    $pad_idx = 0;
    while (count($data_cw) < $total_data_codewords) {
        $data_cw[] = $pad_bytes[$pad_idx % 2];
        $pad_idx++;
    }

    // 2. Galois Field GF(256) (polinomial primitif 0x11D) & Reed-Solomon
    $gf_exp = array_fill(0, 512, 0);
    $gf_log = array_fill(0, 256, 0);
    $x = 1;
    for ($i = 0; $i < 255; $i++) {
        $gf_exp[$i] = $x;
        $gf_log[$x] = $i;
        $x <<= 1;
        if ($x & 0x100) {
            $x ^= 0x11D;
        }
    }
    for ($i = 255; $i < 512; $i++) {
        $gf_exp[$i] = $gf_exp[$i - 255];
    }

    $gf_mul = static function (int $a, int $b) use ($gf_exp, $gf_log): int {
        if ($a === 0 || $b === 0) return 0;
        return $gf_exp[$gf_log[$a] + $gf_log[$b]];
    };

    // Generator polynomial untuk $ec_per_block
    $gen = [1];
    for ($i = 0; $i < $ec_per_block; $i++) {
        $next = array_fill(0, count($gen) + 1, 0);
        $alpha = $gf_exp[$i];
        for ($j = 0; $j < count($gen); $j++) {
            $next[$j]     ^= $gen[$j];
            $next[$j + 1] ^= $gf_mul($gen[$j], $alpha);
        }
        $gen = $next;
    }

    $data_blocks = [];
    $ec_blocks   = [];
    for ($b = 0; $b < $num_blocks; $b++) {
        $slice = array_slice($data_cw, $b * $data_per_block, $data_per_block);
        $data_blocks[] = $slice;

        $buf = array_merge($slice, array_fill(0, $ec_per_block, 0));
        for ($i = 0; $i < $data_per_block; $i++) {
            $coef = $buf[$i];
            if ($coef !== 0) {
                for ($j = 0; $j < count($gen); $j++) {
                    $buf[$i + $j] ^= $gf_mul($gen[$j], $coef);
                }
            }
        }
        $ec_blocks[] = array_slice($buf, $data_per_block);
    }

    // Interleave data + EC codewords
    $final_cw = [];
    for ($i = 0; $i < $data_per_block; $i++) {
        for ($b = 0; $b < $num_blocks; $b++) {
            $final_cw[] = $data_blocks[$b][$i];
        }
    }
    for ($i = 0; $i < $ec_per_block; $i++) {
        for ($b = 0; $b < $num_blocks; $b++) {
            $final_cw[] = $ec_blocks[$b][$i];
        }
    }

    $stream = '';
    foreach ($final_cw as $cw) {
        $stream .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
    }
    if ($version >= 2) {
        $stream .= '0000000'; // 7 remainder bits untuk versi 2..6
    }

    // 3. Matriks modul & pola fungsi (finder, separator, timing, alignment, reserved format)
    $grid = array_fill(0, $dim, array_fill(0, $dim, -1));
    $func = array_fill(0, $dim, array_fill(0, $dim, false));

    $set_func = static function (int $r, int $c, int $val) use (&$grid, &$func, $dim): void {
        if ($r >= 0 && $r < $dim && $c >= 0 && $c < $dim) {
            $grid[$r][$c] = $val;
            $func[$r][$c] = true;
        }
    };

    $draw_finder = static function (int $top, int $left) use ($set_func): void {
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                if ($r === -1 || $r === 7 || $c === -1 || $c === 7) {
                    $set_func($top + $r, $left + $c, 0);
                } elseif ($r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4)) {
                    $set_func($top + $r, $left + $c, 1);
                } else {
                    $set_func($top + $r, $left + $c, 0);
                }
            }
        }
    };

    $draw_finder(0, 0);
    $draw_finder(0, $dim - 7);
    $draw_finder($dim - 7, 0);

    // Alignment patterns
    foreach ($align_coords as $ar) {
        foreach ($align_coords as $ac) {
            $overlaps_finder = ($ar <= 8 && $ac <= 8)
                || ($ar <= 8 && $ac >= $dim - 8)
                || ($ar >= $dim - 8 && $ac <= 8);
            if ($overlaps_finder) {
                continue;
            }
            for ($r = -2; $r <= 2; $r++) {
                for ($c = -2; $c <= 2; $c++) {
                    $val = (abs($r) === 2 || abs($c) === 2 || ($r === 0 && $c === 0)) ? 1 : 0;
                    $set_func($ar + $r, $ac + $c, $val);
                }
            }
        }
    }

    // Timing patterns
    for ($i = 8; $i < $dim - 8; $i++) {
        $val = ($i % 2 === 0) ? 1 : 0;
        if (!$func[6][$i]) $set_func(6, $i, $val);
        if (!$func[$i][6]) $set_func($i, 6, $val);
    }

    // Dark module & reserve format area
    $set_func(4 * $version + 9, 8, 1);
    for ($i = 0; $i < 9; $i++) {
        if (!$func[8][$i]) $set_func(8, $i, 0);
        if (!$func[$i][8]) $set_func($i, 8, 0);
    }
    for ($i = 0; $i < 8; $i++) {
        if (!$func[8][$dim - 1 - $i]) $set_func(8, $dim - 1 - $i, 0);
        if (!$func[$dim - 1 - $i][8]) $set_func($dim - 1 - $i, 8, 0);
    }

    // 4. Penempatan bit data zig-zag
    $bit_idx = 0;
    $stream_len = strlen($stream);
    $up = true;
    for ($col = $dim - 1; $col > 0; $col -= 2) {
        if ($col === 6) {
            $col--;
        }
        for ($step = 0; $step < $dim; $step++) {
            $r = $up ? ($dim - 1 - $step) : $step;
            for ($dx = 0; $dx < 2; $dx++) {
                $c = $col - $dx;
                if (!$func[$r][$c]) {
                    $bit = ($bit_idx < $stream_len) ? (int)$stream[$bit_idx] : 0;
                    $grid[$r][$c] = $bit;
                    $bit_idx++;
                }
            }
        }
        $up = !$up;
    }

    // 5. Evaluasi 8 pola mask dan pilih penalti terendah
    $mask_fn = static function (int $m, int $r, int $c): bool {
        return match ($m) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => (((int)floor($r / 2) + (int)floor($c / 3)) % 2) === 0,
            5 => (($r * $c) % 2) + (($r * $c) % 3) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => false,
        };
    };

    $calc_format_bits = static function (int $mask): int {
        // EC Level M = 00 -> data = (0 << 3) | mask = mask
        $data = $mask;
        $rem = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if ($rem & (1 << $i)) {
                $rem ^= (0x537 << ($i - 10));
            }
        }
        return (($data << 10) | $rem) ^ 0x5412;
    };

    $apply_format = static function (array &$mat, int $mask) use ($dim, $calc_format_bits): void {
        $fmt = $calc_format_bits($mask);
        $coords1 = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        $coords2 = [
            [$dim - 1, 8], [$dim - 2, 8], [$dim - 3, 8], [$dim - 4, 8],
            [$dim - 5, 8], [$dim - 6, 8], [$dim - 7, 8],
            [8, $dim - 8], [8, $dim - 7], [8, $dim - 6], [8, $dim - 5],
            [8, $dim - 4], [8, $dim - 3], [8, $dim - 2], [8, $dim - 1],
        ];
        for ($i = 0; $i < 15; $i++) {
            $bit = ($fmt >> (14 - $i)) & 1;
            [$r1, $c1] = $coords1[$i];
            [$r2, $c2] = $coords2[$i];
            $mat[$r1][$c1] = $bit;
            $mat[$r2][$c2] = $bit;
        }
    };

    $calc_penalty = static function (array $mat) use ($dim): int {
        $score = 0;
        // Rule 1: 5+ berturut-turut warna sama
        for ($r = 0; $r < $dim; $r++) {
            $run_r = 1;
            $run_c = 1;
            for ($i = 1; $i < $dim; $i++) {
                if ($mat[$r][$i] === $mat[$r][$i - 1]) {
                    $run_r++;
                } else {
                    if ($run_r >= 5) $score += 3 + ($run_r - 5);
                    $run_r = 1;
                }
                if ($mat[$i][$r] === $mat[$i - 1][$r]) {
                    $run_c++;
                } else {
                    if ($run_c >= 5) $score += 3 + ($run_c - 5);
                    $run_c = 1;
                }
            }
            if ($run_r >= 5) $score += 3 + ($run_r - 5);
            if ($run_c >= 5) $score += 3 + ($run_c - 5);
        }
        // Rule 2: blok 2x2 warna sama
        for ($r = 0; $r < $dim - 1; $r++) {
            for ($c = 0; $c < $dim - 1; $c++) {
                $v = $mat[$r][$c];
                if ($v === $mat[$r][$c + 1] && $v === $mat[$r + 1][$c] && $v === $mat[$r + 1][$c + 1]) {
                    $score += 3;
                }
            }
        }
        // Rule 4: rasio modul gelap
        $dark = 0;
        for ($r = 0; $r < $dim; $r++) {
            for ($c = 0; $c < $dim; $c++) {
                if ($mat[$r][$c] === 1) $dark++;
            }
        }
        $pct = ($dark * 100) / ($dim * $dim);
        $k = (int)floor(abs($pct - 50) / 5);
        $score += $k * 10;
        return $score;
    };

    $best_mat = null;
    $best_score = PHP_INT_MAX;
    for ($m = 0; $m < 8; $m++) {
        $cand = $grid;
        for ($r = 0; $r < $dim; $r++) {
            for ($c = 0; $c < $dim; $c++) {
                if (!$func[$r][$c] && $mask_fn($m, $r, $c)) {
                    $cand[$r][$c] ^= 1;
                }
            }
        }
        $apply_format($cand, $m);
        $sc = $calc_penalty($cand);
        if ($sc < $best_score) {
            $best_score = $sc;
            $best_mat = $cand;
        }
    }

    // 6. Render SVG dengan quiet zone 4 modul
    $quiet = 4;
    $total = $dim + ($quiet * 2);
    $rects = '';
    for ($r = 0; $r < $dim; $r++) {
        for ($c = 0; $c < $dim; $c++) {
            if ($best_mat[$r][$c] === 1) {
                $x = $c + $quiet;
                $y = $r + $quiet;
                $rects .= "<rect x=\"{$x}\" y=\"{$y}\" width=\"1\" height=\"1\"/>";
            }
        }
    }

    return sprintf(
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" shape-rendering="crispEdges" role="img" aria-label="QR Code %s" style="display:block;background:#fff;"><g fill="#000">%s</g></svg>',
        $total,
        $total,
        $size,
        $size,
        htmlspecialchars($text, ENT_QUOTES, 'UTF-8'),
        $rects
    );
}
