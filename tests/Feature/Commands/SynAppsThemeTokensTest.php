<?php

declare(strict_types=1);

it('lists the resolved tokens', function () {
    fakeThemeTokens(
        ['brand' => ['base' => '#30498e', 'dark' => '#8fa3e6'], 'gradients' => ['primary' => 'linear-gradient(#fff, #000)']],
        null,
        bind: true,
    );

    $this->artisan('synapps:theme:tokens')
        ->expectsOutputToContain('--color-brand-500: #30498e')
        ->expectsOutputToContain('--color-gradient: linear-gradient(#fff, #000)')
        ->expectsOutputToContain('.dark')
        ->assertExitCode(0);
});

it('says so when no tokens are configured', function () {
    fakeThemeTokens(null, null, bind: true);

    $this->artisan('synapps:theme:tokens')
        ->expectsOutputToContain('No design tokens')
        ->assertExitCode(0);
});

it('fails and names the problem when a value is invalid', function () {
    fakeThemeTokens(['brand' => ['base' => 'red']], null, bind: true);

    $this->artisan('synapps:theme:tokens')
        ->expectsOutputToContain('brand.base is not a #rgb or #rrggbb colour')
        ->assertExitCode(1);
});
