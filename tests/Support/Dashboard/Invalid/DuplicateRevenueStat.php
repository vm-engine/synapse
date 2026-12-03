<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard\Invalid;

use VmEngine\Synapse\Dashboard\StatWidget;

final class DuplicateRevenueStat extends StatWidget
{
    public function value(): int
    {
        return 1;
    }
}
