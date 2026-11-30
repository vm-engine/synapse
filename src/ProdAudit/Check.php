<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit;

interface Check
{
    public function name(): string;

    /**
     * Read-only. Never write here: writing belongs to a Finding's Fix.
     *
     * @return list<Finding>
     */
    public function run(): array;
}
