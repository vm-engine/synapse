<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit\Checks;

use VmEngine\Synapse\ProdAudit\Check;
use VmEngine\Synapse\ProdAudit\Finding;

/** Sanity-checks the CSP hosts from synapps/config/apps.json that SecureHeaders merges in. Report-only. */
final class CspCheck implements Check
{
    public function name(): string
    {
        return 'Content-Security-Policy';
    }

    public function run(): array
    {
        $findings = [];
        $csp = (array) config('synapps.apps.csp', []);

        foreach ($csp as $directive => $sources) {
            foreach ((array) $sources as $source) {
                if (in_array($source, ['*', 'http:', 'https:'], true)) {
                    $findings[] = Finding::fail(
                        "CSP {$directive} allows any origin ({$source})",
                        hint: "List only the hosts you need in synapps/config/apps.json (csp.{$directive}).",
                    );
                }
            }
        }

        $script = (array) ($csp['script_src'] ?? []);

        foreach (["'unsafe-eval'", "'unsafe-inline'"] as $keyword) {
            if (in_array($keyword, $script, true)) {
                $findings[] = Finding::fail(
                    "CSP script_src allows {$keyword}",
                    hint: 'Remove it from csp.script_src in synapps/config/apps.json: scripts get a per-request nonce instead.',
                );
            }
        }

        if (config('livewire.csp_safe') !== true) {
            $findings[] = Finding::warn(
                'Livewire csp_safe is off, so Alpine needs unsafe-eval',
                hint: 'Synapse forces livewire.csp_safe on; check that nothing overrides it.',
            );
        }

        return $findings === [] ? [Finding::pass('CSP has no wildcard or unsafe script sources')] : $findings;
    }
}
