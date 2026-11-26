<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Contracts;

/**
 * Tells dbconf() whose values to use. synapps-tenancy binds one that returns the active tenant's
 * id; without it Synapse's NoConfigTenant answers null and every value is central.
 */
interface ConfigTenant
{
    /** The active tenant's id, or null in the central (global) context. */
    public function id(): ?int;
}
