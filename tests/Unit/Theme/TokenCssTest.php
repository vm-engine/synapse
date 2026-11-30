<?php

declare(strict_types=1);

use VmEngine\Synapse\Theme\TokenCss;

it('renders the variables as unlayered :root and .dark blocks', function () {
    expect(TokenCss::render(['--color-brand-500' => '#30498e'], ['--color-brand-500' => '#8fa3e6']))
        ->toBe(':root{--color-brand-500:#30498e;}.dark,:root:has(.dark){--color-brand-500:#8fa3e6;}')
        ->and(TokenCss::render(['--color-brand-500' => '#30498e'], []))->toBe(':root{--color-brand-500:#30498e;}')
        ->and(TokenCss::render([], []))->toBe('');
});
