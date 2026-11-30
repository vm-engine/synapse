<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Theme;

/**
 * Renders resolved token variables. The :root block is unlayered, so it beats Tailwind's layered
 * theme variables and the theme's own :root rules that load before it; dark values use the same
 * selector pair as the themes' own dark rules. Keys and values must already be validated.
 */
final class TokenCss
{
    /**
     * @param  array<string, string>  $light  variable => value
     * @param  array<string, string>  $dark  variable => value
     */
    public static function render(array $light, array $dark): string
    {
        $css = '';

        if ($light !== []) {
            $css .= ':root{'.self::declarations($light).'}';
        }

        if ($dark !== []) {
            $css .= '.dark,:root:has(.dark){'.self::declarations($dark).'}';
        }

        return $css;
    }

    /** @param  array<string, string>  $variables */
    private static function declarations(array $variables): string
    {
        $out = '';

        foreach ($variables as $name => $value) {
            $out .= "{$name}:{$value};";
        }

        return $out;
    }
}
