<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard;

use VmEngine\Synapse\Dashboard\StatWidget;

final class BrokenStat extends StatWidget
{
    public function label(): string
    {
        return 'Broken';
    }

    public function order(): int
    {
        return 40;
    }

    public function value(): int
    {
        throw new \RuntimeException('boom');
    }
}
