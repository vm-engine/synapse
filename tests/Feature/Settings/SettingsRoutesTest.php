<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Tests\Support\Settings\ShopSettings;
use VmEngine\Synapse\Settings\SettingsRegistry;
use VmEngine\Synapse\Settings\SettingsRoutes;

it('registers the settings page inside the module group, passing the module as a route default', function () {
    app(SettingsRegistry::class)->register(ShopSettings::class);

    Route::name('shop.')->prefix('shop')->group(fn () => SettingsRoutes::register('shop'));
    Route::getRoutes()->refreshNameLookups();

    expect(route('shop.settings', absolute: false))->toBe('/shop/settings')
        ->and(Route::getRoutes()->getByName('shop.settings')?->defaults)->toMatchArray(['module' => 'shop']);
});

it('registers nothing for a module without settings', function () {
    Route::name('blog.')->prefix('blog')->group(fn () => SettingsRoutes::register('blog'));
    Route::getRoutes()->refreshNameLookups();

    expect(Route::has('blog.settings'))->toBeFalse();
});
