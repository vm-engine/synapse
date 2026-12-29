<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use VmEngine\Synapse\ProdAudit\EnvFile;
use VmEngine\Synapse\ProdAudit\FileBackup;

beforeEach(fn () => $this->sandbox = prodAuditSandbox());
afterEach(fn () => File::deleteDirectory($this->sandbox));

it('reads, replaces and appends keys, ignoring quotes, inline comments and commented keys', function () {
    $path = "{$this->sandbox}/.env";
    file_put_contents($path, "APP_ENV=\"local\"\nAPP_DEBUG=true # dev\n# APP_URL=http://x\n");
    $env = new EnvFile($path, new FileBackup);

    expect($env->exists())->toBeTrue()
        ->and($env->get('APP_ENV'))->toBe('local')
        ->and($env->get('APP_DEBUG'))->toBe('true')
        ->and($env->get('APP_URL'))->toBeNull();

    $env->set('APP_ENV', 'production');
    $env->set('APP_URL', 'https://x.test');

    expect(file_get_contents($path))
        ->toContain("APP_ENV=production\n")
        ->toContain("APP_URL=https://x.test\n")
        ->toContain('# APP_URL=http://x');
});

it('backs the file up once per run with 0600 permissions', function () {
    $path = "{$this->sandbox}/.env";
    file_put_contents($path, "APP_ENV=local\n");
    $env = new EnvFile($path, new FileBackup);

    $env->set('APP_ENV', 'staging');
    $env->set('APP_ENV', 'production');

    $backups = glob("{$path}.bak-*");
    expect($backups)->toHaveCount(1)
        ->and(file_get_contents($backups[0]))->toBe("APP_ENV=local\n")
        ->and(fileperms($backups[0]) & 0777)->toBe(0600);
})->skipOnWindows(); // needs Unix file permissions or symlinks

it('reports a missing file', function () {
    expect((new EnvFile("{$this->sandbox}/.env", new FileBackup))->exists())->toBeFalse();
});
