<?php

declare(strict_types=1);

use VmEngine\Synapse\Robots\Robots;

it('starts with nothing restricted', function () {
    expect(robots()->isNoindex())->toBeFalse()
        ->and(robots()->isNofollow())->toBeFalse();
});

it('only ever adds restrictions, and chains', function () {
    robots()->noindex()->nofollow();

    expect(robots()->isNoindex())->toBeTrue()
        ->and(robots()->isNofollow())->toBeTrue();
});

it('is one instance for the request and a fresh one for the next', function () {
    robots()->noindex();

    expect(app(Robots::class))->toBe(robots())
        ->and(robots()->isNoindex())->toBeTrue();

    app()->forgetScopedInstances();

    expect(robots()->isNoindex())->toBeFalse();
});
