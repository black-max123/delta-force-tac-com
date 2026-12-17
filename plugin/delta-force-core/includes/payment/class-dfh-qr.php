<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Pure-PHP EMVCo VietQR Payload Builder + ISO/IEC 18004 QR Code SVG Generator (Versions 1-10, Byte Mode, ECC-L).
 * 100% không phụ thuộc thư viện ngoài / Node.js / Composer — tương thích tuyệt đối Shared Hosting TENTEN.
 */
final class DFH_QR
{
    /**
     * Tạo chuỗi VietQR chuẩn EMVCo (NAPAS 247) kèm CRC-16/CCITT-FALSE.
     */
    public static function build_vietqr_payload(
        string $bankBin,
        string $accountNo,
        int $amountVnd,
        string $transferContent,
        string $accountName = ''
    ): string {
        $bin = preg_replace('/\D/', '', $bankBin) ?: '970422'; // Default MB Bank BIN for sandbox preview
        $acc = preg_replace('/[^A-Za-z0-9]/', '', $accountNo) ?: '0000000000';
        $memo = substr(preg_replace('/[^A-Za-z0-9 \-_]/', '', self::ascii_clean($transferContent)) ?: 'DFH', 0, 50);

        // Tag 38: Merchant Account Information (NAPAS 247)
        $beneficiary = self::tlv('00', $bin) . self::tlv('01', $acc);
        $napas = self::tlv('00', 'A000000727')
            . self::tlv('01', $beneficiary)
            . self::tlv('02', 'QRIBFTTA');

        $payload = self::tlv('00', '01') // Payload Format Indicator
            . self::tlv('01', '12') // Dynamic QR (12)
            . self::tlv('38', $napas)
            . self::tlv('53', '704') // Currency VND (704)
            . ($amountVnd > 0 ? self::tlv('54', (string) $amountVnd) : '')
            . self::tlv('58', 'VN');

        if ($accountName !== '') {
            $cleanName = strtoupper(substr(preg_replace('/[^A-Za-z0-9 ]/', '', self::ascii_clean($accountName)) ?: 'DELTA FORCE', 0, 25));
            $payload .= self::tlv('59', $cleanName);
        }

        $payload .= self::tlv('62', self::tlv('08', $memo));
        $payload .= '6304';
        $payload .= self::crc16_ccitt($payload);

        return $payload;
    }

    private static function tlv(string $tag, string $value): string
    {
        return $tag . str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    public static function crc16_ccitt(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($data[$i]) << 8);
            for ($j = 0; $j < 8; $j++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    private static function ascii_clean(string $text): string
    {
        $map = [
            'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a', 'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
            'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
            'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
            'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'đ' => 'd',
            'À' => 'A', 'Á' => 'A', 'Ạ' => 'A', 'Ả' => 'A', 'Ã' => 'A', 'Â' => 'A', 'Ầ' => 'A', 'Ấ' => 'A', 'Ậ' => 'A', 'Ẩ' => 'A', 'Ẫ' => 'A', 'Ă' => 'A', 'Ằ' => 'A', 'Ắ' => 'A', 'Ặ' => 'A', 'Ẳ' => 'A', 'Ẵ' => 'A',
            'È' => 'E', 'É' => 'E', 'Ẹ' => 'E', 'Ẻ' => 'E', 'Ẽ' => 'E', 'Ê' => 'E', 'Ề' => 'E', 'Ế' => 'E', 'Ệ' => 'E', 'Ể' => 'E', 'Ễ' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Ị' => 'I', 'Ỉ' => 'I', 'Ĩ' => 'I',
            'Ò' => 'O', 'Ó' => 'O', 'Ọ' => 'O', 'Ỏ' => 'O', 'Õ' => 'O', 'Ô' => 'O', 'Ồ' => 'O', 'Ố' => 'O', 'Ộ' => 'O', 'Ổ' => 'O', 'Ỗ' => 'O', 'Ơ' => 'O', 'Ờ' => 'O', 'Ớ' => 'O', 'Ợ' => 'O', 'Ở' => 'O', 'Ỡ' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Ụ' => 'U', 'Ủ' => 'U', 'Ũ' => 'U', 'Ư' => 'U', 'Ừ' => 'U', 'Ứ' => 'U', 'Ự' => 'U', 'Ử' => 'U', 'Ữ' => 'U',
            'Ỳ' => 'Y', 'Ý' => 'Y', 'Ỵ' => 'Y', 'Ỷ' => 'Y', 'Ỹ' => 'Y', 'Đ' => 'D',
        ];

        return strtr($text, $map);
    }

    /**
     * Render mã QR chuẩn ISO/IEC 18004 (Byte Mode, ECC Level L, Version 1..10) sang SVG sắc nét.
     */
    public static function render_svg(string $data, int $sizePx = 220, bool $isSandbox = true, string $label = ''): string
    {
        $bytes = substr($data, 0, 270);
        $matrix = self::encode_qr_matrix($bytes);
        $dim = count($matrix);
        $quiet = 3;
        $total = $dim + ($quiet * 2);

        $paths = [];
        for ($y = 0; $y < $dim; $y++) {
            for ($x = 0; $x < $dim; $x++) {
                if ($matrix[$y][$x] === 1) {
                    $px = $x + $quiet;
                    $py = $y + $quiet;
                    $paths[] = "M{$px},{$py}h1v1h-1z";
                }
            }
        }
        $pathD = implode('', $paths);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $sizePx . '" height="' . ($isSandbox ? $sizePx + 22 : $sizePx) . '" viewBox="0 0 ' . $total . ' ' . ($isSandbox ? $total + 5 : $total) . '" shape-rendering="crispEdges" role="img" aria-label="' . esc_attr($label ?: 'Mã QR Thanh Toán') . '">';
        $svg .= '<rect width="' . $total . '" height="' . ($isSandbox ? $total + 5 : $total) . '" fill="#ffffff"/>';
        $svg .= '<path d="' . $pathD . '" fill="#0b0e14"/>';
        if ($isSandbox) {
            $bannerY = $total;
            $svg .= '<rect x="0" y="' . $bannerY . '" width="' . $total . '" height="5" fill="#f59e0b"/>';
            $svg .= '<text x="' . ($total / 2) . '" y="' . ($bannerY + 3.6) . '" text-anchor="middle" font-size="2.7" font-family="monospace" font-weight="bold" fill="#0b0e14">QR THU NGHIEM · KHONG CHUYEN TIEN THAT</text>';
        }
        $svg .= '</svg>';

        return $svg;
    }

    /**
     * Bảng thông số QR Level L (Version 1..10): [data_codewords, ec_per_block, num_blocks_g1, data_per_block_g1, num_blocks_g2, data_per_block_g2, align_centers].
     *
     * @return array<int, array{0:int,1:int,2:int,3:int,4:int,5:int,6:list<int>}>
     */
    private static function version_specs(): array
    {
        return [
            1 => [19, 7, 1, 19, 0, 0, []],
            2 => [34, 10, 1, 34, 0, 0, [6, 18]],
            3 => [55, 15, 1, 55, 0, 0, [6, 22]],
            4 => [80, 20, 1, 80, 0, 0, [6, 26]],
            5 => [108, 26, 1, 108, 0, 0, [6, 30]],
            6 => [136, 18, 2, 68, 0, 0, [6, 34]],
            7 => [156, 20, 2, 78, 0, 0, [6, 22, 38]],
            8 => [194, 24, 2, 97, 0, 0, [6, 24, 42]],
            9 => [232, 30, 2, 116, 0, 0, [6, 26, 46]],
            10 => [274, 18, 2, 68, 2, 69, [6, 28, 50]],
        ];
    }

    /**
     * @return list<list<int>>
     */
    private static function encode_qr_matrix(string $data): array
    {
        $len = strlen($data);
        $specs = self::version_specs();
        $version = 10;
        foreach ($specs as $v => $spec) {
            $charCountBits = $v <= 9 ? 8 : 16;
            $capacityBytes = intdiv(($spec[0] * 8) - 4 - $charCountBits, 8);
            if ($len <= $capacityBytes) {
                $version = $v;
                break;
            }
        }
        $spec = $specs[$version];
        [$totalDataCw, $ecPerBlock, $g1Blocks, $g1Data, $g2Blocks, $g2Data, $alignCenters] = $spec;

        // 1. Build bit stream: Byte mode (0100) + length + payload + terminator + pad bytes
        $bits = '0100';
        $charCountBits = $version <= 9 ? 8 : 16;
        $bits .= str_pad(decbin($len), $charCountBits, '0', STR_PAD_LEFT);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $maxBits = $totalDataCw * 8;
        $bits .= str_repeat('0', min(4, max(0, $maxBits - strlen($bits))));
        while (strlen($bits) % 8 !== 0) {
            $bits .= '0';
        }
        $dataCw = [];
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $dataCw[] = bindec(substr($bits, $i, 8));
        }
        $pads = [0xEC, 0x11];
        $pIdx = 0;
        while (count($dataCw) < $totalDataCw) {
            $dataCw[] = $pads[$pIdx % 2];
            $pIdx++;
        }

        // 2. Split into blocks and compute Reed-Solomon EC codewords
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        $genPoly = self::rs_generator($ecPerBlock);
        for ($b = 0; $b < $g1Blocks; $b++) {
            $blk = array_slice($dataCw, $offset, $g1Data);
            $offset += $g1Data;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rs_remainder($blk, $genPoly);
        }
        for ($b = 0; $b < $g2Blocks; $b++) {
            $blk = array_slice($dataCw, $offset, $g2Data);
            $offset += $g2Data;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rs_remainder($blk, $genPoly);
        }

        // 3. Interleave codewords
        $interleaved = [];
        $maxBlockLen = max($g1Data, $g2Data);
        for ($i = 0; $i < $maxBlockLen; $i++) {
            foreach ($dataBlocks as $blk) {
                if (isset($blk[$i])) {
                    $interleaved[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $blk) {
                $interleaved[] = $blk[$i];
            }
        }
        $bitStream = '';
        foreach ($interleaved as $cw) {
            $bitStream .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }

        // 4. Initialize matrix & place function patterns
        $size = 17 + ($version * 4);
        $matrix = array_fill(0, $size, array_fill(0, $size, 0));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        self::place_finder($matrix, $reserved, 0, 0, $size);
        self::place_finder($matrix, $reserved, $size - 7, 0, $size);
        self::place_finder($matrix, $reserved, 0, $size - 7, $size);

        // Alignment patterns
        $acCount = count($alignCenters);
        for ($i = 0; $i < $acCount; $i++) {
            for ($j = 0; $j < $acCount; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $acCount - 1) || ($i === $acCount - 1 && $j === 0)) {
                    continue;
                }
                self::place_alignment($matrix, $reserved, $alignCenters[$i], $alignCenters[$j]);
            }
        }

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $val = ($i % 2 === 0) ? 1 : 0;
            $matrix[6][$i] = $val;
            $reserved[6][$i] = true;
            $matrix[$i][6] = $val;
            $reserved[$i][6] = true;
        }

        // Dark module
        $matrix[$size - 8][8] = 1;
        $reserved[$size - 8][8] = true;

        // Reserve format info areas
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }

        // Version info (versions >= 7)
        if ($version >= 7) {
            $vBits = self::version_info_bits($version);
            for ($i = 0; $i < 18; $i++) {
                $bit = ($vBits >> $i) & 1;
                $r = intdiv($i, 3);
                $c = $size - 11 + ($i % 3);
                $matrix[$r][$c] = $bit;
                $reserved[$r][$c] = true;
                $matrix[$c][$r] = $bit;
                $reserved[$c][$r] = true;
            }
        }

        // 5. Place data bits + apply Mask Pattern 0: (row + col) % 2 === 0
        $bitIdx = 0;
        $bitTotal = strlen($bitStream);
        $up = true;
        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $up ? ($size - 1 - $step) : $step;
                for ($dx = 0; $dx <= 1; $dx++) {
                    $c = $col - $dx;
                    if (! $reserved[$row][$c]) {
                        $b = ($bitIdx < $bitTotal) ? (int) $bitStream[$bitIdx] : 0;
                        $bitIdx++;
                        if ((($row + $c) % 2) === 0) {
                            $b ^= 1;
                        }
                        $matrix[$row][$c] = $b;
                    }
                }
            }
            $up = ! $up;
        }

        // 6. Write format info for ECC-L (01) + Mask 0 (000) => 15-bit encoded = 0x77C4 (111011111000100)
        $fmt = 0x77C4;
        for ($i = 0; $i < 6; $i++) {
            $bit = ($fmt >> (14 - $i)) & 1;
            $matrix[8][$i] = $bit;
            $matrix[$size - 1 - $i][8] = $bit;
        }
        $matrix[8][7] = ($fmt >> 8) & 1;
        $matrix[8][8] = ($fmt >> 7) & 1;
        $matrix[7][8] = ($fmt >> 6) & 1;
        $matrix[$size - 7][8] = ($fmt >> 8) & 1;
        $matrix[8][$size - 8] = ($fmt >> 7) & 1;
        $matrix[8][$size - 7] = ($fmt >> 6) & 1;
        for ($i = 0; $i < 6; $i++) {
            $bit = ($fmt >> (5 - $i)) & 1;
            $matrix[5 - $i][8] = $bit;
            $matrix[8][$size - 6 + $i] = $bit;
        }

        return $matrix;
    }

    /**
     * @param  list<list<int>>  $m
     * @param  list<list<bool>>  $r
     */
    private static function place_finder(array &$m, array &$r, int $x0, int $y0, int $size): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $x0 + $dx;
                $y = $y0 + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                    continue;
                }
                $dark = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6)
                    && ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6 || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4));
                $m[$y][$x] = $dark ? 1 : 0;
                $r[$y][$x] = true;
            }
        }
    }

    /**
     * @param  list<list<int>>  $m
     * @param  list<list<bool>>  $r
     */
    private static function place_alignment(array &$m, array &$r, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dark = max(abs($dx), abs($dy)) !== 1;
                $m[$cy + $dy][$cx + $dx] = $dark ? 1 : 0;
                $r[$cy + $dy][$cx + $dx] = true;
            }
        }
    }

    private static function version_info_bits(int $version): int
    {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }

        return ($version << 12) | $rem;
    }

    private static function gf_mul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    /**
     * @return list<int>
     */
    private static function rs_generator(int $degree): array
    {
        $res = array_fill(0, $degree, 0);
        $res[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $res[$j] = self::gf_mul($res[$j], $root);
                if ($j + 1 < $degree) {
                    $res[$j] ^= $res[$j + 1];
                }
            }
            $root = self::gf_mul($root, 0x02);
        }

        return $res;
    }

    /**
     * @param  list<int>  $data
     * @param  list<int>  $gen
     * @return list<int>
     */
    private static function rs_remainder(array $data, array $gen): array
    {
        $deg = count($gen);
        $rem = array_fill(0, $deg, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $deg; $i++) {
                $rem[$i] ^= self::gf_mul($gen[$i], $factor);
            }
        }

        return $rem;
    }
}
