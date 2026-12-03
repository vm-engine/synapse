<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard\Invalid;

use VmEngine\Synapse\Dashboard\StatWidget;

final class BlankAclStat extends StatWidget
{
    public function value(): int
    {
        return 1;
    }

    public function acl(): ?string
    {
        return '';
    }
}
