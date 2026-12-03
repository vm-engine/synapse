<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard;

use VmEngine\Synapse\Dashboard\StatWidget;

final class RevenueStat extends StatWidget
{
    public function label(): string
    {
        return 'Revenue';
    }

    public function order(): int
    {
        return 10;
    }

    public function value(): int
    {
        return 1500000;
    }
}
