<?php

declare(strict_types=1);

/**
 * `select.form-input` turns the native arrow off (appearance: none), so it has to draw its own.
 * The old <x-synapse-select> wrapper that used to supply an arrow element was removed in 3.0, which
 * left every plain <select class="form-input"> in the modules without any arrow.
 */
function selectArrowCss(): string
{
    return (string) file_get_contents(__DIR__.'/../../../stubs/synapps/resources/css/synapse-components.css');
}

it('draws a chevron for a single-value form select, because the native arrow is turned off', function () {
    $css = selectArrowCss();

    preg_match('/^select\.form-input\s*\{(.*?)^\}/ms', $css, $base);
    preg_match('/^select\.form-input:not\(\[multiple\]\):not\(\[size\]\)\s*\{(.*?)^\}/ms', $css, $chevron);

    expect($base[1])->toContain('appearance-none')
        ->not->toContain('bg-none')
        ->and($chevron[1] ?? '')->toContain('data:image/svg+xml')
        ->toContain('background-repeat: no-repeat')
        ->toContain('background-position: right 1rem center');
});

it('gives the chevron a lighter colour on dark surfaces', function () {
    preg_match('/^\.dark select\.form-input:not\(\[multiple\]\):not\(\[size\]\)\s*\{(.*?)^\}/ms', selectArrowCss(), $dark);

    expect($dark[1] ?? '')->toContain('data:image/svg+xml')
        // light mode uses slate-500 (#64748b), dark mode must not
        ->not->toContain('%2364748b');
});

it('leaves multi-select lists and sized selects without a chevron', function () {
    expect(selectArrowCss())->not->toMatch('/^select\.form-input\[multiple\]\s*\{[^}]*data:image/m');
});
