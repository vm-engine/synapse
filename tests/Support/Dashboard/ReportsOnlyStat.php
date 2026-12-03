<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard;

use VmEngine\Synapse\Dashboard\StatWidget;

final class ReportsOnlyStat extends StatWidget
{
    public function label(): string
    {
        return 'Reports only';
    }

    public function order(): int
    {
        return 100;
    }

    public function value(): int
    {
        return 1;
    }

    public function dashboards(): array
    {
        return ['reports'];
    }
}
