<?php

declare(strict_types=1);

use VmEngine\Synapse\Models\Config;

it('reads and writes the tenant value by default and the central one with central: true', function () {
    dbconf(['pm.invoice.vat' => '11']);
    actAsConfigTenant(5);

    expect(dbconf('pm.invoice.vat'))->toBe('11');

    dbconf(['pm.invoice.vat' => '12']);
    dbconf(['pm.invoice.rounding' => 'up'], central: true);

    expect(dbconf('pm.invoice.vat'))->toBe('12')
        ->and(dbconf('pm.invoice.vat', central: true))->toBe('11')
        ->and(dbconf('pm.invoice.rounding'))->toBe('up')
        ->and(Config::query()->where('tenant_id', 5)->pluck('key')->all())->toBe(['invoice.vat']);
});
