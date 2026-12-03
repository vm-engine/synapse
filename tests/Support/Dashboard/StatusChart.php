<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard;

use VmEngine\Synapse\Dashboard\ChartWidget;

final class StatusChart extends ChartWidget
{
    public function type(): string
    {
        return 'donut';
    }

    public function series(): array
    {
        return [3, 5];
    }

    public function labels(): array
    {
        return ['Open', 'Closed'];
    }

    public function order(): int
    {
        return 20;
    }
}
