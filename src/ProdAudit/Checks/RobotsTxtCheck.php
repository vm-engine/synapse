<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit\Checks;

use RuntimeException;
use VmEngine\Synapse\ProdAudit\Check;
use VmEngine\Synapse\ProdAudit\FileBackup;
use VmEngine\Synapse\ProdAudit\Finding;
use VmEngine\Synapse\ProdAudit\Fix;

/** Production should not block crawlers: every non-empty `Disallow:` rule is removed by the fix. */
final class RobotsTxtCheck implements Check
{
    private const BLOCKING = '/^\s*Disallow:\s*[^\s#]/i';

    public function __construct(private readonly FileBackup $backup) {}

    public function name(): string
    {
        return 'robots.txt';
    }

    public function run(): array
    {
        $path = public_path('robots.txt');

        if (! is_file($path)) {
            return [Finding::warn('public/robots.txt is missing', hint: 'Without one, crawlers assume everything is allowed.')];
        }

        $blocked = count(array_filter(
            preg_split('/\R/', (string) file_get_contents($path)) ?: [],
            fn (string $line): bool => preg_match(self::BLOCKING, $line) === 1,
        ));

        if ($blocked === 0) {
            return [Finding::pass('robots.txt does not block any path')];
        }

        return [Finding::fail(
            "robots.txt disallows {$blocked} path(s)",
            new Fix('Remove the Disallow rules from public/robots.txt', function () use ($path): void {
                $this->backup->make($path);

                if (file_put_contents($path, self::emptied((string) file_get_contents($path))) === false) {
                    throw new RuntimeException("Could not write {$path}.");
                }
            }),
        )];
    }

    /** Drop every blocking Disallow line; make sure an empty `Disallow:` (allow all) remains. */
    public static function emptied(string $contents): string
    {
        $lines = array_values(array_filter(
            preg_split('/\R/', $contents) ?: [],
            fn (string $line): bool => preg_match(self::BLOCKING, $line) !== 1,
        ));

        foreach ($lines as $line) {
            if (preg_match('/^\s*Disallow:\s*$/i', $line) === 1) {
                return implode("\n", $lines);
            }
        }

        foreach ($lines as $index => $line) {
            if (preg_match('/^\s*User-agent:/i', $line) === 1) {
                array_splice($lines, $index + 1, 0, ['Disallow:']);

                return implode("\n", $lines);
            }
        }

        return implode("\n", ['User-agent: *', 'Disallow:', ...$lines]);
    }
}
