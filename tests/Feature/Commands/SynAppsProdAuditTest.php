<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use VmEngine\Synapse\Console\Commands\SynAppsProdAudit;
use VmEngine\Synapse\ProdAudit\Check;
use VmEngine\Synapse\ProdAudit\Checks\CacheCheck;
use VmEngine\Synapse\ProdAudit\Checks\EnvCheck;
use VmEngine\Synapse\ProdAudit\Checks\LogSecretsCheck;
use VmEngine\Synapse\ProdAudit\Checks\RobotsTxtCheck;
use VmEngine\Synapse\ProdAudit\EnvFile;
use VmEngine\Synapse\ProdAudit\FileBackup;

beforeEach(function () {
    $this->sandbox = prodAuditSandbox();
    $this->envPath = "{$this->sandbox}/.env";
    $this->robotsPath = "{$this->sandbox}/public/robots.txt";
    $this->logPath = "{$this->sandbox}/storage/logs/laravel.log";

    file_put_contents($this->envPath, "APP_ENV=local\nAPP_DEBUG=true\nAPP_URL=http://x.test\nAPP_KEY=base64:abc\n");
    file_put_contents($this->robotsPath, "User-agent: *\nDisallow: /admin\n");
    file_put_contents($this->logPath, "password=hunter2\n");

    // Test seam: the command takes its checks from this binding when present. Cache is stubbed so
    // --fix never runs the real `optimize` against the sandbox.
    $backup = new FileBackup;
    app()->bind(SynAppsProdAudit::CHECKS_BINDING, fn () => [
        new EnvCheck(new EnvFile($this->envPath, $backup)),
        new RobotsTxtCheck($backup),
        new LogSecretsCheck,
        new CacheCheck(missing: fn (): array => []),
    ]);
});

afterEach(fn () => File::deleteDirectory($this->sandbox));

it('is a dry-run by default: reports, writes nothing, exits 1 while something fails', function () {
    $env = file_get_contents($this->envPath);

    $this->artisan('synapps:prod-audit')
        ->expectsOutputToContain('Dry-run')
        ->expectsOutputToContain('APP_ENV is not production')
        ->expectsOutputToContain('robots.txt disallows 1 path(s)')
        ->expectsOutputToContain('1 line(s) contain credentials')
        ->assertExitCode(1);

    expect(file_get_contents($this->envPath))->toBe($env)
        ->and(file_get_contents($this->robotsPath))->toContain('Disallow: /admin')
        ->and(file_get_contents($this->logPath))->toContain('hunter2');
});

it('applies every fix with --fix --force and exits 0', function () {
    $this->artisan('synapps:prod-audit --fix --force')->assertExitCode(0);

    expect(file_get_contents($this->envPath))
        ->toContain("APP_ENV=production\n")->toContain("APP_DEBUG=false\n")->toContain("APP_URL=https://x.test\n")
        ->and(file_get_contents($this->robotsPath))->not->toContain('/admin')
        ->and(file_get_contents($this->logPath))->not->toContain('hunter2');
});

it('applies nothing when every --fix prompt is declined', function () {
    $env = file_get_contents($this->envPath);

    $this->artisan('synapps:prod-audit --fix')
        ->expectsConfirmation('  Apply: Set APP_ENV=production in .env?', 'no')
        ->expectsConfirmation('  Apply: Set APP_DEBUG=false in .env?', 'no')
        ->expectsConfirmation('  Apply: Set APP_URL=https://x.test in .env?', 'no')
        ->expectsConfirmation('  Apply: Remove the Disallow rules from public/robots.txt?', 'no')
        ->expectsConfirmation('  Apply: Redact storage/logs/laravel.log in place (no backup: it would keep the secrets)?', 'no')
        ->doesntExpectOutputToContain('Done:')
        ->assertExitCode(1);

    expect(file_get_contents($this->envPath))->toBe($env)
        ->and(file_get_contents($this->robotsPath))->toContain('Disallow: /admin')
        ->and(file_get_contents($this->logPath))->toContain('hunter2')
        ->and(glob("{$this->sandbox}/.env.bak-*"))->toBe([]);
});

it('says --force does nothing without --fix', function () {
    $this->artisan('synapps:prod-audit --force')
        ->expectsOutputToContain('--force has no effect without --fix')
        ->assertExitCode(1);
});

it('keeps going when a check throws and reports it as a failure', function () {
    app()->bind(SynAppsProdAudit::CHECKS_BINDING, fn () => [
        new class implements Check
        {
            public function name(): string
            {
                return 'Boom';
            }

            public function run(): array
            {
                throw new RuntimeException('boom');
            }
        },
        new LogSecretsCheck,
    ]);

    $this->artisan('synapps:prod-audit')
        ->expectsOutputToContain('check could not run: boom')
        ->expectsOutputToContain('Sensitive data in logs')
        ->assertExitCode(1);
});

it('runs the real default checks when nothing is bound', function () {
    app()->offsetUnset(SynAppsProdAudit::CHECKS_BINDING);
    Http::fake();

    $this->artisan('synapps:prod-audit')
        ->expectsOutputToContain('Environment (.env)')
        ->expectsOutputToContain('Web server (http to https)')
        ->expectsOutputToContain('Caches');
});
