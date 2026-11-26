<?php

declare(strict_types=1);

namespace Tests\Support\Settings;

use VmEngine\Synapse\Resources\Field;
use VmEngine\Synapse\Settings\Settings;

/** Every allowed field type plus a feature, stored under "shop.checkout.*". */
final class ShopSettings extends Settings
{
    public static function module(): string
    {
        return 'shop';
    }

    public static function key(): ?string
    {
        return 'checkout';
    }

    public function label(): string
    {
        return 'Checkout';
    }

    public function fields(): array
    {
        return [
            Field::text('store_name')->default('My Shop')->description('Shown on invoices'),
            Field::textarea('footer'),
            Field::number('vat')->default(11)->required()->rules(['min:0', 'max:100']),
            Field::select('currency', ['IDR' => 'Rupiah', 'USD' => 'US Dollar'])->default('IDR'),
            Field::select('warehouse', fn (): array => [1 => 'Main', 2 => 'Backup']),
            Field::date('opens_on'),
            Field::toggle('guest_checkout')->default(true),
        ];
    }

    public function features(): array
    {
        return [Field::toggle('reviews')->label('Product reviews')->description('Let customers rate products')];
    }
}
