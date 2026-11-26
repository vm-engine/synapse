<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Settings;

use RuntimeException;

final class InvalidSettingsException extends RuntimeException
{
    public static function for(string $class, string $reason): self
    {
        return new self("Settings {$class}: {$reason}");
    }
}
