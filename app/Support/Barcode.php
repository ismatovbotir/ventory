<?php

namespace App\Support;

use InvalidArgumentException;

/** Code 128 (set B) barcodes as inline SVG, for scanners that can't read QR codes. */
class Barcode
{
    /** Bar and space widths of the symbols 0–105 (103–105 are the start codes), then stop. */
    private const PATTERNS = '212222222122222221121223121322131222122213122312132212221213221312231212112232122132122231113222123122123221223211221132221231213212223112312131311222321122321221312212322112322211212123212321232121111323131123131321112313132113132311211313231113231311112133112331132131113123113321133121313121211331231131213113213311213131311123311321331121312113312311332111314111221411431111111224111422121124121421141122141221112214112412122114122411142112142211241211221114413111241112134111111242121142121241114212124112124211411212421112421211212141214121412121111143111341131141114113114311411113411311113141114131311141411131211412211214211232';

    private const START_B = 104;

    private const STOP = '2331112';

    /** @return int[] symbol values: start, data, check */
    public static function symbols(string $text): array
    {
        if (! preg_match('/^[\x20-\x7E]+$/', $text)) {
            throw new InvalidArgumentException('Code 128 B takes printable ASCII only.');
        }
        $values = array_map(fn ($c) => ord($c) - 32, str_split($text));
        $sum = self::START_B;
        foreach ($values as $i => $v) {
            $sum += ($i + 1) * $v;
        }

        return [self::START_B, ...$values, $sum % 103];
    }

    public static function pattern(int $symbol): string
    {
        return substr(self::PATTERNS, $symbol * 6, 6);
    }

    public static function svg(string $text, int $height = 40): string
    {
        $widths = implode('', array_map(self::pattern(...), self::symbols($text))).self::STOP;
        $x = 10; // quiet zone
        $path = '';
        foreach (str_split($widths) as $i => $w) {
            if ($i % 2 === 0) {
                $path .= "M{$x} 0h{$w}v{$height}h-{$w}z";
            }
            $x += (int) $w;
        }
        $x += 10;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$x.' '.$height.'" preserveAspectRatio="none" shape-rendering="crispEdges"><path d="'.$path.'" fill="#000"/></svg>';
    }
}
