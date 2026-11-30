<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit\Checks;

use VmEngine\Synapse\ProdAudit\Check;
use VmEngine\Synapse\ProdAudit\Finding;

/** Secrets inside the web root and dev leftovers. Report-only: deleting files is too destructive to automate. */
final class ExposedFilesCheck implements Check
{
    private const SENSITIVE = ['.env', '.git', 'composer.json', 'composer.lock', 'vendor/autoload.php', 'artisan'];

    public function name(): string
    {
        return 'Exposed files and dev leftovers';
    }

    public function run(): array
    {
        $findings = [];

        foreach (self::SENSITIVE as $name) {
            if (file_exists(public_path($name)) || is_link(public_path($name))) {
                $findings[] = Finding::fail(
                    "public/{$name} is inside the web root",
                    hint: 'Point the web server document root at public/ only, and remove the file from public/.',
                );
            }
        }

        if (is_dir(base_path('synapps/modules/dummy'))) {
            $findings[] = Finding::warn(
                'The dummy module is installed',
                hint: 'Remove it before going live: php artisan synapps:remove-module dummy',
            );
        }

        return $findings === [] ? [Finding::pass('No secrets in the web root, no dev leftovers')] : $findings;
    }
}
