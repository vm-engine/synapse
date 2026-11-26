<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Services;

use VmEngine\Synapse\Contracts\ConfigTenant;

/** The binding until a tenancy package provides one: always central. */
final class NoConfigTenant implements ConfigTenant
{
    public function id(): ?int
    {
        return null;
    }
}
