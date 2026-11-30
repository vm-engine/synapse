<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit\Checks;

use VmEngine\Synapse\ProdAudit\Check;
use VmEngine\Synapse\ProdAudit\Finding;
use VmEngine\Synapse\ProdAudit\Fix;
use VmEngine\Synapse\ProdAudit\LogRedactor;

/** Credentials in storage/logs/*.log. Reports counts only, never the matched text. */
final class LogSecretsCheck implements Check
{
    public function __construct(private readonly LogRedactor $redactor = new LogRedactor) {}

    public function name(): string
    {
        return 'Sensitive data in logs';
    }

    public function run(): array
    {
        $findings = [];

        foreach (glob(storage_path('logs').'/*.log') ?: [] as $file) {
            $count = $this->redactor->countAffectedLines($file);

            if ($count > 0) {
                $name = basename($file);
                $findings[] = Finding::fail(
                    "storage/logs/{$name}: {$count} line(s) contain credentials or sensitive data",
                    new Fix("Redact storage/logs/{$name} in place (no backup: it would keep the secrets)", function () use ($file): void {
                        $this->redactor->redactFile($file);
                    }),
                );
            }
        }

        return $findings === [] ? [Finding::pass('No credentials found in storage/logs')] : $findings;
    }
}
