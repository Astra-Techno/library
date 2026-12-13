<?php

declare(strict_types=1);

namespace Library;

/**
 * Draws a Code 128 barcode as SVG, so a member can show their library card on
 * the phone and staff can scan it with the app's camera scanner (or any
 * barcode scanner). No image library and no outside service needed.
 */
final class Barcode
{
    /** Bar and space widths for each Code 128 symbol value, 0 to 105. */
    private const PATTERNS = [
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
    private const START_B = 104;
    private const START_C = 105;
    private const STOP = '2331112';
    private const QUIET = 10;

    /**
     * The symbol values for $text: code set C (two digits per symbol) for an
     * even number of digits, otherwise code set B (printable ASCII).
     *
     * @return list<int>
     */
    public static function values(string $text): array
    {
        if ($text === '' || !preg_match('/^[\x20-\x7E]+$/', $text)) {
            throw new \InvalidArgumentException('Code 128 needs printable ASCII text.');
        }
        if (ctype_digit($text) && strlen($text) % 2 === 0) {
            $values = [self::START_C];
            foreach (str_split($text, 2) as $pair) {
                $values[] = (int) $pair;
            }
        } else {
            $values = [self::START_B];
            foreach (str_split($text) as $ch) {
                $values[] = ord($ch) - 32;
            }
        }
        $sum = $values[0];
        foreach (array_slice($values, 1) as $i => $v) {
            $sum += ($i + 1) * $v;
        }
        $values[] = $sum % 103;
        return $values;
    }

    /** Bars as 1s and spaces as 0s, one per module, without the quiet zones. */
    public static function modules(string $text): string
    {
        $widths = implode('', array_map(static fn (int $v) => self::PATTERNS[$v], self::values($text))) . self::STOP;
        $out = '';
        foreach (str_split($widths) as $i => $w) {
            $out .= str_repeat($i % 2 === 0 ? '1' : '0', (int) $w);
        }
        return $out;
    }

    /** An SVG barcode that stretches to the width of its box. */
    public static function svg(string $text, string $label = ''): string
    {
        $bits = self::modules($text);
        $width = strlen($bits) + 2 * self::QUIET;
        $rects = '';
        $len = strlen($bits);
        for ($i = 0; $i < $len; $i++) {
            if ($bits[$i] !== '1') {
                continue;
            }
            $run = strspn($bits, '1', $i);
            $rects .= '<rect x="' . ($i + self::QUIET) . '" y="0" width="' . $run . '" height="40"/>';
            $i += $run - 1;
        }
        return '<svg class="barcode" viewBox="0 0 ' . $width . ' 40" preserveAspectRatio="none" role="img" aria-label="'
            . e($label !== '' ? $label : 'Barcode ' . $text) . '" shape-rendering="crispEdges">'
            . '<rect x="0" y="0" width="' . $width . '" height="40" fill="#fff"/><g fill="#111">' . $rects . '</g></svg>';
    }
}
