<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit;

use Closure;

/** A change the command may apply with --fix. `$apply` throws on failure. */
final readonly class Fix
{
    /** @param  Closure(): void  $apply */
    public function __construct(public string $description, public Closure $apply) {}
}
