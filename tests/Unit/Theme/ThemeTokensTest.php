<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use VmEngine\Synapse\Theme\ThemeTokens;

it('emits nothing without tokens', function () {
    $tokens = fakeThemeTokens();

    expect($tokens->css())->toBe('')
        ->and($tokens->resolved())->toBe(['light' => [], 'dark' => []])
        ->and($tokens->problems())->toBe([]);
});

it('generates a whole scale from a base colour', function () {
    $tokens = fakeThemeTokens(['brand' => ['base' => '#30498e'], 'accent' => ['base' => '#fb5414']]);
    $light = $tokens->resolved()['light'];

    expect($light)->toHaveCount(23)
        ->and($light['--color-brand-500'])->toBe('#30498e')
        ->and($light)->toHaveKeys(['--color-brand-25', '--color-brand-950', '--color-accent-50', '--color-accent-950'])
        ->and($light)->not->toHaveKey('--color-accent-25')
        ->and($tokens->resolved()['dark'])->toBe([]);
});

it('lets pinned shades win over the generated ones', function () {
    $light = fakeThemeTokens(['brand' => ['base' => '#30498e', 'shades' => ['600' => '#283E80', '25' => '#abc']]])->resolved()['light'];

    expect($light['--color-brand-600'])->toBe('#283e80')
        ->and($light['--color-brand-25'])->toBe('#aabbcc')
        ->and($light['--color-brand-700'])->toMatch('/^#[0-9a-f]{6}$/');
});

it('generates a dark scale from the dark base', function () {
    $resolved = fakeThemeTokens(['brand' => ['base' => '#30498e', 'dark' => '#8fa3e6']])->resolved();

    expect($resolved['dark'])->toHaveCount(12)
        ->and($resolved['dark']['--color-brand-500'])->toBe('#8fa3e6')
        ->and($resolved['light']['--color-brand-500'])->toBe('#30498e');
});

it('names gradients, with primary as the unsuffixed variable', function () {
    $resolved = fakeThemeTokens(['gradients' => [
        'primary' => 'linear-gradient(135deg, #ffbc99 0%, #ff5246 100%)',
        'blue' => ['light' => 'linear-gradient(135deg, #1febeb, #4a2eeb)', 'dark' => 'linear-gradient(135deg, #0a7a7a, #2a1a8a)'],
        'plain' => 'radial-gradient(circle, #fff, #000)',
    ]])->resolved();

    expect($resolved['light'])->toBe([
        '--color-gradient' => 'linear-gradient(135deg, #ffbc99 0%, #ff5246 100%)',
        '--color-gradient-blue' => 'linear-gradient(135deg, #1febeb, #4a2eeb)',
        '--color-gradient-plain' => 'radial-gradient(circle, #fff, #000)',
    ])->and($resolved['dark'])->toBe(['--color-gradient-blue' => 'linear-gradient(135deg, #0a7a7a, #2a1a8a)']);
});

it('replaces a colour entirely when the override gives a base', function () {
    $resolved = fakeThemeTokens(
        ['brand' => ['base' => '#30498e', 'dark' => '#8fa3e6', 'shades' => ['600' => '#283e80']]],
        ['brand' => ['base' => '#0f766e']],
    )->resolved();

    expect($resolved['light']['--color-brand-500'])->toBe('#0f766e')
        ->and($resolved['light']['--color-brand-600'])->not->toBe('#283e80')
        ->and($resolved['dark'])->toBe([]);
});

it('merges per key when the override gives no base', function () {
    $resolved = fakeThemeTokens(
        ['brand' => ['base' => '#30498e', 'shades' => ['600' => '#283e80', '700' => '#1f3270']]],
        ['brand' => ['dark' => '#8fa3e6', 'shades' => ['600' => '#111111']]],
    )->resolved();

    expect($resolved['light']['--color-brand-600'])->toBe('#111111')
        ->and($resolved['light']['--color-brand-700'])->toBe('#1f3270')
        ->and($resolved['light']['--color-brand-500'])->toBe('#30498e')
        ->and($resolved['dark']['--color-brand-500'])->toBe('#8fa3e6');
});

it('replaces a gradient per key and keeps the others', function () {
    $light = fakeThemeTokens(
        ['gradients' => ['primary' => 'linear-gradient(#fff, #000)', 'blue' => 'linear-gradient(#00f, #0ff)']],
        ['gradients' => ['blue' => 'linear-gradient(#f00, #ff0)']],
    )->resolved()['light'];

    expect($light['--color-gradient'])->toBe('linear-gradient(#fff, #000)')
        ->and($light['--color-gradient-blue'])->toBe('linear-gradient(#f00, #ff0)');
});

it('skips an invalid value, keeps the valid ones and reports a problem', function (array $tokens) {
    Log::spy();
    $theme = fakeThemeTokens(['brand' => ['base' => '#30498e']] + $tokens);

    expect($theme->resolved()['light']['--color-brand-500'])->toBe('#30498e')
        ->and($theme->problems())->not->toBe([]);

    Log::shouldHaveReceived('warning');
})->with([
    'colour name' => [['accent' => ['base' => 'red']]],
    'colour injection' => [['accent' => ['base' => '#fff;}body{display:none']]],
    'unknown step' => [['accent' => ['base' => '#fb5414', 'shades' => ['25' => '#ffffff']]]],
    'bad shade value' => [['accent' => ['base' => '#fb5414', 'shades' => ['500' => 'blue']]]],
    'gradient with brace' => [['gradients' => ['x' => 'linear-gradient(red); } body { color: red']]],
    'gradient with semicolon' => [['gradients' => ['x' => 'linear-gradient(#fff, #000);']]],
    'gradient with tag' => [['gradients' => ['x' => 'linear-gradient(#fff, </style>)']]],
    'gradient with url' => [['gradients' => ['x' => 'linear-gradient(url(https://evil.test/a.png), #000)']]],
    'gradient not a gradient' => [['gradients' => ['x' => 'red']]],
    'gradient unbalanced' => [['gradients' => ['x' => 'linear-gradient(#fff, #000']]],
    'gradient bad name' => [['gradients' => ['Bad Name' => 'linear-gradient(#fff, #000)']]],
    'colour is not an object' => [['accent' => 'orange']],
]);

it('keeps an invalid value out of the CSS', function () {
    $css = fakeThemeTokens(['gradients' => ['x' => 'linear-gradient(#fff, #000);} body{display:none']])->css();

    expect($css)->toBe('');
});

it('reports invalid JSON and emits nothing from that file', function () {
    $tokens = fakeThemeTokens(['brand' => ['base' => '#30498e']]);
    $dir = dirname((new ReflectionClass($tokens))->getProperty('themeJson')->getValue($tokens)());
    file_put_contents($dir.'/theme.token.json', '{ not json');

    expect($tokens->resolved()['light']['--color-brand-500'])->toBe('#30498e')
        ->and(implode(' ', $tokens->problems()))->toContain('not valid JSON');
});

it('picks up a changed file without a restart', function () {
    $tokens = fakeThemeTokens(['brand' => ['base' => '#30498e']]);
    $before = $tokens->resolved()['light']['--color-brand-500'];

    $dir = dirname((new ReflectionClass($tokens))->getProperty('themeJson')->getValue($tokens)());
    file_put_contents($dir.'/theme.json', json_encode(['tokens' => ['brand' => ['base' => '#0f766e']]]));
    touch($dir.'/theme.json', time() + 10);

    expect($before)->toBe('#30498e')
        ->and($tokens->resolved()['light']['--color-brand-500'])->toBe('#0f766e');
});

it('logs a problem once per file change, even across instances (php-fpm builds a new one per request)', function () {
    Log::spy();
    $dir = sys_get_temp_dir().'/synapse-tokens-once-'.bin2hex(random_bytes(6));
    mkdir($dir);
    file_put_contents("{$dir}/theme.json", json_encode(['id' => 'test', 'tokens' => ['accent' => ['base' => 'red']]]));

    $make = fn (): ThemeTokens => new ThemeTokens(fn (): string => "{$dir}/theme.json", fn (): string => "{$dir}/theme.token.json");

    expect($make()->problems())->not->toBe([])
        ->and($make()->problems())->not->toBe([]);

    Log::shouldHaveReceived('warning')->once();

    File::deleteDirectory($dir);
});
