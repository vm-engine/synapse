<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard;

use VmEngine\Synapse\Dashboard\StatWidget;

final class AdminOnlyStat extends StatWidget
{
    public function label(): string
    {
        return 'Admin only';
    }

    public function order(): int
    {
        return 5;
    }

    public function value(): int
    {
        return 7;
    }

    public function acl(): ?string
    {
        return 'shop.admin';
    }
}
