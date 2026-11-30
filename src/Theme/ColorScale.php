<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Theme;

use InvalidArgumentException;

/**
 * Generates a brand/accent colour scale from one base colour in OKLCH, so only the lightness
 * (and a little chroma) changes from step to step. The base itself is step 500.
 */
final class ColorScale
{
    public const BRAND_STEPS = [25, 50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    public const ACCENT_STEPS = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    private const L_MAX = 0.985;

    private const L_MIN = 0.18;

    /** step => how far the lightness travels from the base towards L_MAX (1 = all the way) */
    private const LIGHTER = [25 => 1.00, 50 => 0.93, 100 => 0.80, 200 => 0.62, 300 => 0.43, 400 => 0.22];

    /** step => how far the lightness travels from the base towards L_MIN */
    private const DARKER = [600 => 0.14, 700 => 0.30, 800 => 0.46, 900 => 0.62, 950 => 0.78];

    /** '#rgb' or '#rrggbb' (any case) as '#rrggbb', or null for anything else. */
    public static function normalizeHex(mixed $hex): ?string
    {
        if (! is_string($hex) || preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/D', $hex) !== 1) {
            return null;
        }

        $digits = strtolower(substr($hex, 1));

        if (strlen($digits) === 3) {
            $digits = $digits[0].$digits[0].$digits[1].$digits[1].$digits[2].$digits[2];
        }

        return '#'.$digits;
    }

    /**
     * @param  list<int>  $steps
     * @return array<int, string> step => '#rrggbb'
     */
    public static function generate(string $base, array $steps): array
    {
        $hex = self::normalizeHex($base) ?? throw new InvalidArgumentException("Not a colour: {$base}");
        [$l, $c, $h] = self::toOklch($hex);
        $top = max($l, self::L_MAX);
        $bottom = min($l, self::L_MIN);
        $scale = [];

        foreach ($steps as $step) {
            $scale[$step] = match (true) {
                $step === 500 => $hex,
                isset(self::LIGHTER[$step]) => self::fromOklch($l + ($top - $l) * self::LIGHTER[$step], $c * (1 - 0.85 * self::LIGHTER[$step]), $h),
                isset(self::DARKER[$step]) => self::fromOklch($l - ($l - $bottom) * self::DARKER[$step], $c * (1 - 0.3 * self::DARKER[$step]), $h),
                default => throw new InvalidArgumentException("Unknown scale step {$step}"),
            };
        }

        return $scale;
    }

    /** OKLab lightness of a '#rrggbb' colour, 0 (black) to 1 (white). */
    public static function lightness(string $hex): float
    {
        return self::toOklch($hex)[0];
    }

    /** Euclidean distance in OKLab between two '#rrggbb' colours. */
    public static function distance(string $a, string $b): float
    {
        [$l1, $a1, $b1] = self::toOklab($a);
        [$l2, $a2, $b2] = self::toOklab($b);

        return sqrt(($l1 - $l2) ** 2 + ($a1 - $a2) ** 2 + ($b1 - $b2) ** 2);
    }

    /** @return array{0: float, 1: float, 2: float} */
    private static function toOklab(string $hex): array
    {
        [$r, $g, $b] = array_map(
            fn (string $pair): float => self::toLinear(hexdec($pair) / 255),
            str_split(substr($hex, 1), 2),
        );

        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);

        return [
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
            0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
        ];
    }

    /** @return array{0: float, 1: float, 2: float} lightness, chroma, hue in radians */
    private static function toOklch(string $hex): array
    {
        [$l, $a, $b] = self::toOklab($hex);

        return [$l, sqrt($a * $a + $b * $b), atan2($b, $a)];
    }

    /** '#rrggbb' for the colour, with the chroma reduced until it fits the sRGB gamut. */
    private static function fromOklch(float $l, float $c, float $h): string
    {
        if (self::inGamut($l, $c, $h)) {
            return self::toHex($l, $c, $h);
        }

        [$low, $high] = [0.0, $c];

        for ($i = 0; $i < 24; $i++) {
            $mid = ($low + $high) / 2;
            self::inGamut($l, $mid, $h) ? $low = $mid : $high = $mid;
        }

        return self::toHex($l, $low, $h);
    }

    private static function inGamut(float $l, float $c, float $h): bool
    {
        foreach (self::linearRgb($l, $c, $h) as $channel) {
            if ($channel < -0.0005 || $channel > 1.0005) {
                return false;
            }
        }

        return true;
    }

    private static function toHex(float $l, float $c, float $h): string
    {
        $hex = '#';

        foreach (self::linearRgb($l, $c, $h) as $channel) {
            $hex .= str_pad(dechex((int) round(max(0.0, min(1.0, self::fromLinear($channel))) * 255)), 2, '0', STR_PAD_LEFT);
        }

        return $hex;
    }

    /** @return array{0: float, 1: float, 2: float} linear sRGB, possibly outside 0..1 */
    private static function linearRgb(float $l, float $c, float $h): array
    {
        $a = $c * cos($h);
        $b = $c * sin($h);
        $l_ = ($l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m_ = ($l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s_ = ($l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $l_ - 3.3077115913 * $m_ + 0.2309699292 * $s_,
            -1.2684380046 * $l_ + 2.6097574011 * $m_ - 0.3413193965 * $s_,
            -0.0041960863 * $l_ - 0.7034186147 * $m_ + 1.7076147010 * $s_,
        ];
    }

    private static function toLinear(float $channel): float
    {
        return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    }

    private static function fromLinear(float $channel): float
    {
        $channel = max(0.0, $channel);

        return $channel <= 0.0031308 ? $channel * 12.92 : 1.055 * ($channel ** (1 / 2.4)) - 0.055;
    }
}
