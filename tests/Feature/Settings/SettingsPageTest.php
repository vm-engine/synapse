<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Support\Settings\ShopSettings;
use VmEngine\Synapse\Events\SettingsSaved;
use VmEngine\Synapse\Livewire\SettingsPage;
use VmEngine\Synapse\Models\Config;
use VmEngine\Synapse\Settings\SettingsRegistry;

beforeEach(function () {
    registerSynapseComponents();
    app(SettingsRegistry::class)->register(ShopSettings::class);
    actAsSettingsUser();
});

it('renders a panel with every field, its description and the features', function () {
    Livewire::test(SettingsPage::class, ['module' => 'shop'])
        ->assertSee('Checkout')
        ->assertSeeHtml('wire:model="data.shop-checkout.store_name"')
        ->assertSee('Shown on invoices')
        ->assertSee('Features')
        ->assertSee('Product reviews')
        ->assertSee('Backup')
        ->assertSet('data.shop-checkout.vat', 11)
        ->assertSet('data.shop-checkout.guest_checkout', true)
        ->assertSet('data.shop-checkout.currency', 'IDR')
        ->assertSet('data.shop-checkout.reviews', false)
        ->assertDontSee('Using the global value.');

    expect(synav()->getActiveMenu())->toBe('shop.settings');
});

it('answers 404 for a module without settings and a redirect without the read permission', function () {
    Livewire::test(SettingsPage::class, ['module' => 'blog'])->assertStatus(404);

    actAsSettingsUser(fn (string $ability): bool => $ability !== 'shop.settings.read');

    Livewire::test(SettingsPage::class, ['module' => 'shop'])->assertRedirect();
});

it('writes only the fields that changed, as typed values', function () {
    Livewire::test(SettingsPage::class, ['module' => 'shop'])
        ->set('data.shop-checkout.vat', '12.5')
        ->set('data.shop-checkout.reviews', true)
        ->set('data.shop-checkout.warehouse', '2')
        ->call('save', 'shop-checkout')
        ->assertHasNoErrors()
        ->assertDispatched('notify', variant: 'success');

    expect(Config::query()->orderBy('key')->pluck('value', 'key')->all())
        ->toBe(['checkout.reviews' => '1', 'checkout.vat' => '12.5', 'checkout.warehouse' => '2'])
        ->and(setting('shop.checkout.vat'))->toBe(12.5)
        ->and(setting('shop.checkout.warehouse'))->toBe(2)
        ->and(feature('shop.checkout.reviews'))->toBeTrue();
});

it('validates each field by its type and rules', function () {
    Livewire::test(SettingsPage::class, ['module' => 'shop'])
        ->set('data.shop-checkout.vat', '150')
        ->set('data.shop-checkout.currency', 'EUR')
        ->set('data.shop-checkout.opens_on', 'not a date')
        ->call('save', 'shop-checkout')
        ->assertHasErrors(['data.shop-checkout.vat', 'data.shop-checkout.currency', 'data.shop-checkout.opens_on']);

    expect(Config::query()->count())->toBe(0);
});

it('needs the update permission to save', function () {
    actAsSettingsUser(fn (string $ability): bool => $ability === 'shop.settings.read');

    Livewire::test(SettingsPage::class, ['module' => 'shop'])
        ->assertDontSeeHtml('type="submit"')
        ->call('save', 'shop-checkout')
        ->assertForbidden();
});

it('fires SettingsSaved with only the changed keys', function () {
    Event::fake([SettingsSaved::class]);

    Livewire::test(SettingsPage::class, ['module' => 'shop'])
        ->set('data.shop-checkout.store_name', 'Corner Shop')
        ->call('save', 'shop-checkout');

    Event::assertDispatched(SettingsSaved::class, fn (SettingsSaved $event): bool => $event->module === 'shop'
        && $event->prefix === 'shop.checkout'
        && $event->changes === ['shop.checkout.store_name' => ['old' => 'My Shop', 'new' => 'Corner Shop']]
        && $event->tenantId === null);
});

it('inside a tenant, marks inherited values, saves an override and resets it', function () {
    dbconf(['shop.checkout.vat' => '11']);
    actAsConfigTenant(7);

    Livewire::test(SettingsPage::class, ['module' => 'shop'])
        ->assertSee('Using the global value.')
        ->set('data.shop-checkout.vat', '9')
        ->call('save', 'shop-checkout')
        ->assertSee('Reset to global')
        ->call('resetToGlobal', 'shop.checkout.vat')
        ->assertSet('data.shop-checkout.vat', 11);

    expect(Config::query()->where('tenant_id', 7)->count())->toBe(0)
        ->and(dbconf('shop.checkout.vat', central: true))->toBe('11');
});

it('writes a tenant override for the changed field only', function () {
    actAsConfigTenant(7);

    Livewire::test(SettingsPage::class, ['module' => 'shop'])
        ->set('data.shop-checkout.store_name', 'Tenant Shop')
        ->call('save', 'shop-checkout');

    expect(Config::query()->where('tenant_id', 7)->pluck('key')->all())->toBe(['checkout.store_name'])
        ->and(Config::query()->where('tenant_id', 0)->count())->toBe(0);
});

it("refuses a reset outside a tenant or for another module's setting", function () {
    Livewire::test(SettingsPage::class, ['module' => 'shop'])
        ->call('resetToGlobal', 'shop.checkout.vat')
        ->assertForbidden();

    actAsConfigTenant(7);

    Livewire::test(SettingsPage::class, ['module' => 'shop'])
        ->call('resetToGlobal', 'blog.anything')
        ->assertStatus(404);
});
