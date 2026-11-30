<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit;

use RuntimeException;

/**
 * Copies a file to `<file>.bak-<timestamp>` (0600: a .env copy holds secrets) the first time it
 * is asked in a run; later calls return the same copy so it keeps the pre-fix content.
 */
final class FileBackup
{
    /** @var array<string, string> */
    private array $made = [];

    public function make(string $path): string
    {
        if (isset($this->made[$path])) {
            return $this->made[$path];
        }

        $backup = $path.'.bak-'.date('Ymd-His');

        if (! @copy($path, $backup) || ! @chmod($backup, 0600)) {
            throw new RuntimeException("Could not back up {$path}; fix skipped.");
        }

        return $this->made[$path] = $backup;
    }

    /** @return list<string> */
    public function paths(): array
    {
        return array_values($this->made);
    }
}
