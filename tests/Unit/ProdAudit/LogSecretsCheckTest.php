<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use VmEngine\Synapse\ProdAudit\Checks\LogSecretsCheck;

beforeEach(fn () => $this->sandbox = prodAuditSandbox());
afterEach(fn () => File::deleteDirectory($this->sandbox));

it('passes when there are no logs or they are clean', function () {
    expect((new LogSecretsCheck)->run()[0]->severity->value)->toBe('pass');

    file_put_contents("{$this->sandbox}/storage/logs/laravel.log", "all good\n");

    expect((new LogSecretsCheck)->run()[0]->severity->value)->toBe('pass');
});

it('fails per file with a count and never prints the secret, and the fix cleans it', function () {
    $path = "{$this->sandbox}/storage/logs/laravel-2026-11-30.log";
    file_put_contents($path, "password=hunter2\nfine\n");
    $check = new LogSecretsCheck;

    $findings = $check->run();
    expect($findings)->toHaveCount(1)
        ->and($findings[0]->severity->value)->toBe('fail')
        ->and($findings[0]->message)->toContain('laravel-2026-11-30.log')->toContain('1 line')
        ->and($findings[0]->message)->not->toContain('hunter2');

    ($findings[0]->fix->apply)();

    expect(file_get_contents($path))->not->toContain('hunter2')
        ->and($check->run()[0]->severity->value)->toBe('pass');
});
