<?php

declare(strict_types=1);

use VmEngine\Synapse\Theme\ColorScale;

it('normalises #rgb and #rrggbb, and rejects everything else', function (mixed $input, ?string $expected) {
    expect(ColorScale::normalizeHex($input))->toBe($expected);
})->with([
    'long' => ['#30498E', '#30498e'],
    'short' => ['#abc', '#aabbcc'],
    'no hash' => ['30498e', null],
    'name' => ['red', null],
    'too short' => ['#12', null],
    'script' => ['#fff;}</style>', null],
    'not a string' => [123, null],
]);

it('puts the base exactly on step 500 and fills the whole step list', function () {
    $brand = ColorScale::generate('#30498e', ColorScale::BRAND_STEPS);
    $accent = ColorScale::generate('#fb5414', ColorScale::ACCENT_STEPS);

    expect($brand[500])->toBe('#30498e')
        ->and(array_keys($brand))->toBe(ColorScale::BRAND_STEPS)
        ->and($accent[500])->toBe('#fb5414')
        ->and(array_keys($accent))->toBe(ColorScale::ACCENT_STEPS);
});

it('gets darker with every step', function (string $base) {
    $scale = ColorScale::generate($base, ColorScale::BRAND_STEPS);
    $lightness = array_map(ColorScale::lightness(...), $scale);
    $steps = array_keys($scale);

    foreach ($steps as $i => $step) {
        if ($i > 0) {
            expect($lightness[$step])->toBeLessThan($lightness[$steps[$i - 1]]);
        }
    }
})->with(['navy' => '#30498e', 'orange' => '#fb5414', 'teal' => '#0f766e', 'near white' => '#f0f0f0']);

it('produces valid hex colours', function () {
    foreach (ColorScale::generate('#ff00ff', ColorScale::BRAND_STEPS) as $hex) {
        expect($hex)->toMatch('/^#[0-9a-f]{6}$/');
    }
});

it('stays close to the hand-tuned navy scale of the default theme', function () {
    $hand = [25 => '#f5f7fd', 50 => '#e8eaf6', 100 => '#c5cae9', 200 => '#9fa8da', 300 => '#7986cb', 400 => '#5c6bc0',
        600 => '#283e80', 700 => '#1f3270', 800 => '#17275f', 900 => '#0f1b4d', 950 => '#091036'];
    $generated = ColorScale::generate('#30498e', ColorScale::BRAND_STEPS);

    foreach ($hand as $step => $hex) {
        expect(ColorScale::distance($generated[$step], $hex))->toBeLessThan(0.08, "step {$step}");
    }
});

it('refuses a step outside the known scale', function () {
    expect(fn () => ColorScale::generate('#30498e', [500, 555]))->toThrow(InvalidArgumentException::class);
});
