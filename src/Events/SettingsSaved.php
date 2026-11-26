<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A settings page panel saved or reset values; an auth or audit package can log it. */
final class SettingsSaved
{
    use Dispatchable;

    /**
     * @param  string  $prefix  the panel's key prefix, e.g. "pm.invoice"
     * @param  array<string, array{old: string, new: string}>  $changes  full key => stored value before and after
     * @param  int|null  $tenantId  the tenant whose values changed, null for central
     */
    public function __construct(
        public readonly string $module,
        public readonly string $prefix,
        public readonly array $changes,
        public readonly ?int $tenantId,
    ) {}
}
