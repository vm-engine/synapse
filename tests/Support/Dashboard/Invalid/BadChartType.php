<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard\Invalid;

use VmEngine\Synapse\Dashboard\ChartWidget;

final class BadChartType extends ChartWidget
{
    public function type(): string
    {
        return 'radar';
    }

    public function series(): array
    {
        return [1];
    }
}
