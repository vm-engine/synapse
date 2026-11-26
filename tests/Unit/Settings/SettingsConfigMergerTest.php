<?php

declare(strict_types=1);

use Tests\Support\Settings\ShopSettings;
use VmEngine\Synapse\Settings\SettingsConfigMerger;
use VmEngine\Synapse\Settings\SettingsRegistry;
use VmEngine\Synapse\SynapseServiceProvider;

function shopSettingsRegistry(): SettingsRegistry
{
    $registry = new SettingsRegistry;
    $registry->register(ShopSettings::class);

    return $registry;
}

it("adds a Settings entry under the module's backend nav", function () {
    config(['synapps.nav.backend.shop' => ['name' => 'Shop', 'icon' => 'ph ph-storefront', 'sub' => []]]);

    (new SettingsConfigMerger)->merge(shopSettingsRegistry());

    expect(config('synapps.nav.backend.shop.name'))->toBe('Shop')
        ->and(config('synapps.nav.backend.shop.sub.settings'))->toMatchArray([
            'id' => 'settings',
            'name' => '__Settings',
            'route' => 'shop.settings',
            'acl' => 'shop.settings',
        ]);
});

it('keeps a settings entry module.json already declares', function () {
    config(['synapps.nav.backend.shop.sub.settings' => ['name' => 'Store options', 'route' => 'shop.options']]);

    (new SettingsConfigMerger)->merge(shopSettingsRegistry());

    expect(config('synapps.nav.backend.shop.sub.settings.route'))->toBe('shop.options');
});

it('merges at boot from the registry', function () {
    config(['synapps.modules.shop.settings' => [ShopSettings::class]]);
    app()->forgetInstance(SettingsRegistry::class);

    (new SynapseServiceProvider(app()))->bootSettings();

    expect(config('synapps.nav.backend.shop.sub.settings.route'))->toBe('shop.settings');
});
