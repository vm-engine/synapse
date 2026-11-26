<?php

declare(strict_types=1);

use Tests\Support\Settings\ShopGeneralSettings;
use Tests\Support\Settings\ShopSettings;
use VmEngine\Synapse\Resources\Field;
use VmEngine\Synapse\Settings\InvalidSettingsException;
use VmEngine\Synapse\Settings\Settings;
use VmEngine\Synapse\Settings\SettingsRegistry;

/**
 * A "shop.checkout" settings class with the given declarations; every instance is the same class.
 *
 * @param  list<Field>  $fields
 * @param  list<Field>  $features
 */
function checkoutSettings(array $fields, array $features = []): Settings
{
    return new class($fields, $features) extends Settings
    {
        /**
         * @param  list<Field>  $declaredFields
         * @param  list<Field>  $declaredFeatures
         */
        public function __construct(private readonly array $declaredFields, private readonly array $declaredFeatures) {}

        public static function module(): string
        {
            return 'shop';
        }

        public static function key(): ?string
        {
            return 'checkout';
        }

        public function fields(): array
        {
            return $this->declaredFields;
        }

        public function features(): array
        {
            return $this->declaredFeatures;
        }
    };
}

beforeEach(function () {
    $this->registry = new SettingsRegistry;
});

it('indexes every field and feature under its full key', function () {
    $this->registry->register(ShopSettings::class);
    $this->registry->register(ShopGeneralSettings::class);

    expect($this->registry->entry('shop.checkout.vat')['field']->type)->toBe('number')
        ->and($this->registry->entry('shop.checkout.vat')['feature'])->toBeFalse()
        ->and($this->registry->entry('shop.checkout.reviews')['feature'])->toBeTrue()
        ->and($this->registry->entry('shop.company_name')['settings'])->toBeInstanceOf(ShopGeneralSettings::class)
        ->and($this->registry->modules())->toBe(['shop'])
        ->and(array_map(fn (Settings $settings): string => $settings::prefix(), $this->registry->forModule('shop')))->toBe(['shop.checkout', 'shop'])
        ->and($this->registry->hasModule('blog'))->toBeFalse();
});

it('loads the classes listed in module.json "settings"', function () {
    $this->registry->loadFromConfig(['shop' => ['settings' => [ShopSettings::class]], 'blog' => ['name' => 'Blog']]);

    expect($this->registry->hasModule('shop'))->toBeTrue();
});

it('is a lazy singleton filled from the compiled modules config', function () {
    config(['synapps.modules.shop.settings' => [ShopSettings::class]]);
    app()->forgetInstance(SettingsRegistry::class);

    expect(app(SettingsRegistry::class)->hasModule('shop'))->toBeTrue()
        ->and(app(SettingsRegistry::class))->toBe(app(SettingsRegistry::class));
});

it('throws for a key nobody declares', function () {
    expect(fn () => $this->registry->entry('shop.checkout.nope'))->toThrow(InvalidArgumentException::class, 'not a declared setting');
});

it('replaces a class that registers again', function () {
    $this->registry->registerInstance(checkoutSettings([Field::text('first')]));
    $this->registry->registerInstance(checkoutSettings([Field::text('second')]));

    expect(fn () => $this->registry->entry('shop.checkout.first'))->toThrow(InvalidArgumentException::class)
        ->and($this->registry->entry('shop.checkout.second')['field']->name)->toBe('second');
});

it('rejects invalid declarations', function (Settings $settings, string $reason) {
    expect(fn () => $this->registry->registerInstance($settings))->toThrow(InvalidSettingsException::class, $reason);
})->with([
    'dotted field name' => [fn () => checkoutSettings([Field::text('invoice.vat')]), 'snake_case'],
    'field and feature share a name' => [fn () => checkoutSettings([Field::toggle('reviews')], [Field::toggle('reviews')]), 'declared twice'],
    'relation type' => [fn () => checkoutSettings([Field::belongsTo('category')]), 'settings allow'],
    'feature that is not a toggle' => [fn () => checkoutSettings([], [Field::text('reviews')]), 'must be a toggle'],
    'select without options' => [fn () => checkoutSettings([Field::select('currency', [])]), 'needs options'],
    'nothing declared' => [fn () => checkoutSettings([]), 'declares no fields'],
]);

it('rejects a key that is not snake_case', function () {
    $settings = new class extends Settings
    {
        public static function module(): string
        {
            return 'shop';
        }

        public static function key(): ?string
        {
            return 'Check-out';
        }

        public function fields(): array
        {
            return [Field::text('name')];
        }
    };

    expect(fn () => $this->registry->registerInstance($settings))->toThrow(InvalidSettingsException::class, 'snake_case');
});

it('rejects a second class with the same prefix', function () {
    $this->registry->register(ShopSettings::class);

    expect(fn () => $this->registry->registerInstance(checkoutSettings([Field::text('name')])))
        ->toThrow(InvalidSettingsException::class, 'already declared');
});

it('rejects a missing class and one that is not Settings', function () {
    expect(fn () => $this->registry->register('Nope\\Missing'))->toThrow(InvalidSettingsException::class, 'not found')
        ->and(fn () => $this->registry->register(stdClass::class))->toThrow(InvalidSettingsException::class, 'must extend');
});
