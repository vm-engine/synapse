<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Dashboard;

use InvalidArgumentException;

final class InvalidWidgetException extends InvalidArgumentException
{
    public static function for(string $class, string $reason): self
    {
        return new self("Invalid dashboard widget {$class}: {$reason}.");
    }
}
