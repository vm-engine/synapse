<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use VmEngine\Synapse\Models\Config;
use VmEngine\Synapse\Services\DbConfig;

/**
 * A central "pm.invoice.vat" row plus tenant rows.
 *
 * @param  array<int, string|null>  $tenants  tenant id => value
 */
function seedVatConfig(string $central, array $tenants = []): void
{
    Config::create(['group' => 'pm', 'key' => 'invoice.vat', 'value' => $central]);

    foreach ($tenants as $tenant => $value) {
        Config::create(['group' => 'pm', 'key' => 'invoice.vat', 'value' => $value, 'tenant_id' => $tenant]);
    }
}

it('reads the tenant row, then the central row, then the default', function () {
    seedVatConfig('11', [5 => '12']);

    actAsConfigTenant(5);
    expect((new DbConfig)->get('pm', 'invoice.vat'))->toBe('12');

    actAsConfigTenant(6);
    expect((new DbConfig)->get('pm', 'invoice.vat'))->toBe('11')
        ->and((new DbConfig)->get('pm', 'invoice.missing', 'fallback'))->toBe('fallback');
});

it('treats a tenant row holding NULL as not set', function () {
    seedVatConfig('11', [5 => null]);
    actAsConfigTenant(5);

    expect((new DbConfig)->get('pm', 'invoice.vat'))->toBe('11');
});

it('writes inside a tenant to the tenant row only', function () {
    seedVatConfig('11');
    actAsConfigTenant(5);

    (new DbConfig)->set('pm', 'invoice.vat', '12');

    expect(Config::query()->where('tenant_id', 0)->value('value'))->toBe('11')
        ->and(Config::query()->where('tenant_id', 5)->value('value'))->toBe('12');
});

it('uses only the central row with central: true', function () {
    seedVatConfig('11', [5 => '12']);
    actAsConfigTenant(5);
    $dbConfig = new DbConfig;

    $dbConfig->set('pm', 'invoice.vat', '13', central: true);

    expect($dbConfig->get('pm', 'invoice.vat', central: true))->toBe('13')
        ->and($dbConfig->get('pm', 'invoice.vat'))->toBe('12')
        ->and(Config::query()->where('tenant_id', 5)->value('value'))->toBe('12');
});

it("keeps each tenant's cached values apart in one process", function () {
    seedVatConfig('11', [5 => '12']);
    $dbConfig = new DbConfig;

    actAsConfigTenant(5);
    expect($dbConfig->get('pm', 'invoice.vat'))->toBe('12');

    actAsConfigTenant(6);
    expect($dbConfig->get('pm', 'invoice.vat'))->toBe('11');

    actAsConfigTenant(null);
    expect($dbConfig->get('pm', 'invoice.vat'))->toBe('11');
});

it("drops every tenant's cached copy when a value is written", function () {
    seedVatConfig('11');
    $dbConfig = new DbConfig;
    actAsConfigTenant(5);
    expect($dbConfig->get('pm', 'invoice.vat'))->toBe('11');

    $dbConfig->set('pm', 'invoice.vat', '14', central: true);

    expect($dbConfig->get('pm', 'invoice.vat'))->toBe('14');
});

it('caches what is stored, not the default', function () {
    $dbConfig = new DbConfig;

    expect($dbConfig->get('pm', 'invoice.missing', 'first'))->toBe('first')
        ->and($dbConfig->get('pm', 'invoice.missing', 'second'))->toBe('second');
});

it('puts a tenant back on the central value with forget()', function () {
    seedVatConfig('11', [5 => '12']);
    actAsConfigTenant(5);
    $dbConfig = new DbConfig;

    expect($dbConfig->hasOwn('pm', 'invoice.vat'))->toBeTrue();

    $dbConfig->forget('pm', 'invoice.vat');

    expect($dbConfig->get('pm', 'invoice.vat'))->toBe('11')
        ->and($dbConfig->hasOwn('pm', 'invoice.vat'))->toBeFalse()
        ->and(Config::query()->count())->toBe(1);
});

it('reports which scope has its own row and which tenant is active', function () {
    seedVatConfig('11');
    $dbConfig = new DbConfig;

    expect($dbConfig->hasOwn('pm', 'invoice.vat'))->toBeTrue()
        ->and($dbConfig->tenantId())->toBeNull();

    actAsConfigTenant(5);
    expect($dbConfig->hasOwn('pm', 'invoice.vat'))->toBeFalse()
        ->and($dbConfig->tenantId())->toBe(5);
});

it('behaves exactly as before without a tenancy package', function () {
    $dbConfig = new DbConfig;
    $dbConfig->set('pm', 'invoice.vat', '11');

    expect($dbConfig->get('pm', 'invoice.vat'))->toBe('11')
        ->and(Config::query()->firstOrFail()->tenant_id)->toBe(0);
});

it('reads central when the tenant resolver fails, reporting it once', function () {
    Exceptions::fake();
    seedVatConfig('11', [5 => '12']);
    actAsConfigTenant(new RuntimeException('tenancy is down'));
    $dbConfig = new DbConfig;

    expect($dbConfig->get('pm', 'invoice.vat'))->toBe('11')
        ->and($dbConfig->get('pm', 'invoice.other', 'default'))->toBe('default')
        ->and($dbConfig->tenantId())->toBeNull()
        ->and($dbConfig->hasOwn('pm', 'invoice.vat'))->toBeFalse();

    Exceptions::assertReportedCount(1);
});

it('refuses to write when the tenant resolver fails', function () {
    seedVatConfig('11');
    actAsConfigTenant(new RuntimeException('tenancy is down'));
    $dbConfig = new DbConfig;

    expect(fn () => $dbConfig->set('pm', 'invoice.vat', '99'))->toThrow(RuntimeException::class, 'tenancy is down')
        ->and(fn () => $dbConfig->forget('pm', 'invoice.vat'))->toThrow(RuntimeException::class, 'tenancy is down')
        ->and(Config::query()->value('value'))->toBe('11');
});

it('works on a configs table the tenant_id migration has not reached yet', function () {
    Schema::drop('configs');
    Schema::create('configs', function (Blueprint $table) {
        $table->id();
        $table->string('group')->default('global');
        $table->string('key');
        $table->text('value')->nullable();
        $table->string('label')->nullable();
        $table->timestamps();
        $table->unique(['group', 'key']);
    });
    actAsConfigTenant(5);
    $dbConfig = new DbConfig;

    try {
        $dbConfig->set('pm', 'invoice.vat', '11');

        expect((new DbConfig)->get('pm', 'invoice.vat'))->toBe('11')
            ->and($dbConfig->hasOwn('pm', 'invoice.vat'))->toBeTrue()
            ->and($dbConfig->tenantId())->toBeNull();

        $dbConfig->forget('pm', 'invoice.vat');

        expect((new DbConfig)->get('pm', 'invoice.vat'))->toBeNull();
    } finally {
        // Testbench rolls the migrations back after the test; give it the schema it expects.
        (require __DIR__.'/../../../database/migrations/2026_11_25_000001_add_tenant_id_to_configs_table.php')->up();
    }
});
