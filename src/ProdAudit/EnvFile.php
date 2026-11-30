<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit;

use RuntimeException;

final class EnvFile
{
    public function __construct(private readonly string $path, private readonly FileBackup $backup) {}

    public function exists(): bool
    {
        return is_file($this->path);
    }

    public function get(string $key): ?string
    {
        if (! $this->exists()) {
            return null;
        }

        if (preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', (string) file_get_contents($this->path), $match) !== 1) {
            return null;
        }

        $value = trim($match[1]);

        if (preg_match('/^["\']/', $value) !== 1) {
            $value = trim((string) preg_replace('/\s+#.*$/', '', $value));
        }

        return trim($value, "\"'");
    }

    /** Replace the key's line (or append it), after taking the run's backup. */
    public function set(string $key, string $value): void
    {
        $this->backup->make($this->path);

        $line = "{$key}={$value}";
        $count = 0;
        $contents = (string) preg_replace_callback(
            '/^'.preg_quote($key, '/').'=.*$/m',
            fn (): string => $line,
            (string) file_get_contents($this->path),
            1,
            $count,
        );

        if ($count === 0) {
            $contents = rtrim($contents, "\n")."\n{$line}\n";
        }

        if (file_put_contents($this->path, $contents) === false) {
            throw new RuntimeException("Could not write {$this->path}.");
        }
    }
}
