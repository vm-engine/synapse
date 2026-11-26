<?php

declare(strict_types=1);

use VmEngine\Synapse\Contracts\ConfigTenant;
use VmEngine\Synapse\Services\NoConfigTenant;

it('answers no tenant until a tenancy package binds one', function () {
    expect(app(ConfigTenant::class))->toBeInstanceOf(NoConfigTenant::class)
        ->and(app(ConfigTenant::class)->id())->toBeNull();
});

it('lets a test act as a tenant', function () {
    actAsConfigTenant(5);

    expect(app(ConfigTenant::class)->id())->toBe(5);
});
