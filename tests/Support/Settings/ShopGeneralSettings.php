<?php

declare(strict_types=1);

namespace Tests\Support\Settings;

use VmEngine\Synapse\Resources\Field;
use VmEngine\Synapse\Settings\Settings;

/** No key(): stored straight under the module, as "shop.company_name". */
final class ShopGeneralSettings extends Settings
{
    public static function module(): string
    {
        return 'shop';
    }

    public function fields(): array
    {
        return [Field::text('company_name')];
    }
}
