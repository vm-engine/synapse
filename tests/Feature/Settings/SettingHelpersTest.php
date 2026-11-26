<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Tests\Support\Settings\ShopSettings;
use VmEngine\Synapse\Settings\SettingsRegistry;

beforeEach(function () {
    app(SettingsRegistry::class)->register(ShopSettings::class);
});

it('reads typed values, defaults and tenant values through dbconf()', function () {
    expect(setting('shop.checkout.vat'))->toBe(11)
        ->and(setting('shop.checkout.guest_checkout'))->toBeTrue()
        ->and(setting('shop.checkout.opens_on'))->toBeNull();

    dbconf(['shop.checkout.vat' => '12.5', 'shop.checkout.guest_checkout' => '0']);

    expect(setting('shop.checkout.vat'))->toBe(12.5)
        ->and(setting('shop.checkout.guest_checkout'))->toBeFalse();

    actAsConfigTenant(7);
    dbconf(['shop.checkout.vat' => '10']);

    expect(setting('shop.checkout.vat'))->toBe(10)
        ->and(setting('shop.checkout.vat', central: true))->toBe(12.5);
});

it('reads feature flags as booleans', function () {
    expect(feature('shop.checkout.reviews'))->toBeFalse();

    dbconf(['shop.checkout.reviews' => '1']);

    expect(feature('shop.checkout.reviews'))->toBeTrue();
});

it('throws for an undeclared key or the wrong helper', function () {
    expect(fn () => setting('shop.checkout.nope'))->toThrow(InvalidArgumentException::class, 'not a declared setting')
        ->and(fn () => feature('shop.checkout.vat'))->toThrow(InvalidArgumentException::class, 'read it with setting()')
        ->and(fn () => setting('shop.checkout.reviews'))->toThrow(InvalidArgumentException::class, 'read it with feature()');
});

it('offers @feature in Blade', function () {
    $view = "@feature('shop.checkout.reviews') on @else off @endfeature";

    expect(trim(Blade::render($view)))->toBe('off');

    dbconf(['shop.checkout.reviews' => '1']);

    expect(trim(Blade::render($view)))->toBe('on');
});
