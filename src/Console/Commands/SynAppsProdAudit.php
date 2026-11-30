<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Console\Commands;

use Illuminate\Console\Command;
use Throwable;
use VmEngine\Synapse\ProdAudit\Check;
use VmEngine\Synapse\ProdAudit\Checks\CacheCheck;
use VmEngine\Synapse\ProdAudit\Checks\CspCheck;
use VmEngine\Synapse\ProdAudit\Checks\EnvCheck;
use VmEngine\Synapse\ProdAudit\Checks\ExposedFilesCheck;
use VmEngine\Synapse\ProdAudit\Checks\LogSecretsCheck;
use VmEngine\Synapse\ProdAudit\Checks\RobotsTxtCheck;
use VmEngine\Synapse\ProdAudit\Checks\SessionCheck;
use VmEngine\Synapse\ProdAudit\Checks\WebServerCheck;
use VmEngine\Synapse\ProdAudit\EnvFile;
use VmEngine\Synapse\ProdAudit\FileBackup;
use VmEngine\Synapse\ProdAudit\Finding;
use VmEngine\Synapse\ProdAudit\Severity;

class SynAppsProdAudit extends Command
{
    /** Container key tests bind to replace the default checks. */
    public const CHECKS_BINDING = 'synapse.prod-audit.checks';

    protected $signature = 'synapps:prod-audit
        {--fix : Apply the fixes, asking before each one}
        {--force : With --fix, apply every fix without asking}';

    protected $description = 'Audit production readiness (env, session, CSP, robots.txt, exposed files, logs, https, caches). Dry-run unless --fix is given';

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');

        if ($this->option('force') && ! $fix) {
            $this->components->warn('--force has no effect without --fix: running a dry-run.');
        }

        if (! $fix) {
            $this->components->info('Dry-run: nothing is changed. Re-run with --fix to apply the fixes.');
        }

        $backup = new FileBackup;
        $failing = 0;
        $warnings = 0;

        foreach ($this->checks($backup) as $check) {
            $this->line('<options=bold>'.$check->name().'</>');

            $findings = $this->runCheck($check);
            $this->report($findings);

            if ($fix && $this->applyFixes($findings)) {
                $this->line('  re-checking after the fixes:');
                $findings = $this->runCheck($check);
                $this->report($findings);
            }

            foreach ($findings as $finding) {
                $failing += $finding->severity === Severity::Fail ? 1 : 0;
                $warnings += $finding->severity === Severity::Warn ? 1 : 0;
            }
        }

        $this->newLine();
        $this->line("{$failing} failing, {$warnings} warning(s).");

        foreach ($backup->paths() as $path) {
            $this->line("Backup written (delete it once you no longer need it): {$path}");
        }

        return $failing > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Cache is last so `optimize` caches the already-fixed .env.
     *
     * @return list<Check>
     */
    private function checks(FileBackup $backup): array
    {
        if (app()->bound(self::CHECKS_BINDING)) {
            return app(self::CHECKS_BINDING);
        }

        $env = new EnvFile(base_path('.env'), $backup);

        return [
            new EnvCheck($env),
            new SessionCheck($env),
            new CspCheck,
            new RobotsTxtCheck($backup),
            new ExposedFilesCheck,
            new LogSecretsCheck,
            new WebServerCheck,
            new CacheCheck,
        ];
    }

    /** @return list<Finding> */
    private function runCheck(Check $check): array
    {
        try {
            return $check->run();
        } catch (Throwable $e) {
            return [Finding::fail('check could not run: '.$e->getMessage())];
        }
    }

    /** @param  list<Finding>  $findings */
    private function report(array $findings): void
    {
        foreach ($findings as $finding) {
            [$tag, $color] = match ($finding->severity) {
                Severity::Pass => ['PASS', 'green'],
                Severity::Warn => ['WARN', 'yellow'],
                Severity::Fail => ['FAIL', 'red'],
            };

            $this->line("  <fg={$color}>{$tag}</> {$finding->message}".($finding->fix !== null ? ' <fg=gray>[fixable]</>' : ''));

            if ($finding->hint !== null) {
                foreach (explode("\n", $finding->hint) as $line) {
                    $this->line('       '.$line);
                }
            }
        }
    }

    /**
     * @param  list<Finding>  $findings
     * @return bool whether at least one fix was applied
     */
    private function applyFixes(array $findings): bool
    {
        $applied = false;

        foreach ($findings as $finding) {
            if ($finding->fix === null || $finding->severity === Severity::Pass) {
                continue;
            }

            if (! $this->option('force') && ! $this->confirm("  Apply: {$finding->fix->description}?", false)) {
                $this->line('  skipped');

                continue;
            }

            try {
                ($finding->fix->apply)();
                $this->components->info('Done: '.$finding->fix->description);
                $applied = true;
            } catch (Throwable $e) {
                $this->components->error('Fix failed: '.$e->getMessage());
            }
        }

        return $applied;
    }
}
