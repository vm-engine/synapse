<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use VmEngine\Synapse\Models\Config;

it('stores a row without a tenant as central (tenant_id 0)', function () {
    Config::create(['group' => 'app', 'key' => 'name', 'value' => 'Central']);

    expect(Config::query()->firstOrFail()->tenant_id)->toBe(0);
});

it('keeps group and key unique per tenant, the central row included', function () {
    Config::create(['group' => 'app', 'key' => 'name', 'value' => 'Central']);
    Config::create(['group' => 'app', 'key' => 'name', 'value' => 'Tenant five', 'tenant_id' => 5]);

    expect(Config::query()->count())->toBe(2)
        ->and(fn () => Config::create(['group' => 'app', 'key' => 'name', 'value' => 'Duplicate']))->toThrow(QueryException::class);
});
