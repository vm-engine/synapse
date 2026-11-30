<?php

declare(strict_types=1);

use VmEngine\Synapse\Theme\ThemeTokens;

/** Whitespace-insensitive form of a CSS value, so multi-line gradients compare to JSON strings. */
function normalizedCssValue(string $value): string
{
    return str_replace(['( ', ' )'], ['(', ')'], trim((string) preg_replace('/\s+/', ' ', $value)));
}

it('pins exactly the values the stub theme-base.css declares, so enabling tokens changes nothing', function () {
    $stub = dirname(__DIR__, 3).'/stubs/themes/default';
    $tokens = new ThemeTokens(fn (): string => $stub.'/theme.json', fn (): string => $stub.'/does-not-exist.json');
    $css = (string) file_get_contents($stub.'/css/theme-base.css');
    $light = $tokens->resolved()['light'];

    expect($tokens->problems())->toBe([])
        ->and($light)->toHaveKeys(['--color-brand-500', '--color-accent-500', '--color-gradient', '--color-gradient-blue', '--color-gradient-purple', '--color-gradient-green', '--color-gradient-mix'])
        ->and($tokens->resolved()['dark'])->toBe([]);

    foreach ($light as $variable => $value) {
        expect(preg_match('/^\s*'.preg_quote($variable, '/').':\s*([^;]+);/m', $css, $match))->toBe(1, "{$variable} is not declared in theme-base.css");
        expect(normalizedCssValue($value))->toBe(normalizedCssValue($match[1]), $variable);
    }
});
