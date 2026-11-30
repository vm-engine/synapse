<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit;

enum Severity: string
{
    case Pass = 'pass';
    case Warn = 'warn';
    case Fail = 'fail';
}
