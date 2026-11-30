<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use VmEngine\Synapse\ProdAudit\Checks\SessionCheck;
use VmEngine\Synapse\ProdAudit\EnvFile;
use VmEngine\Synapse\ProdAudit\FileBackup;

beforeEach(fn () => $this->sandbox = prodAuditSandbox());
afterEach(fn () => File::deleteDirectory($this->sandbox));

function sessionCheckFor(string $sandbox, string $env): SessionCheck
{
    file_put_contents("{$sandbox}/.env", $env);

    return new SessionCheck(new EnvFile("{$sandbox}/.env", new FileBackup));
}

it('passes with a secure cookie and lax same_site', function () {
    config(['session.same_site' => 'lax']);

    expect(array_map(fn ($f) => $f->severity->value, sessionCheckFor($this->sandbox, "SESSION_SECURE_COOKIE=true\n")->run()))
        ->toBe(['pass', 'pass']);
});

it('fails an insecure cookie, fixes it, and warns about same_site none', function () {
    config(['session.same_site' => 'none']);
    $check = sessionCheckFor($this->sandbox, "SESSION_SECURE_COOKIE=false\n");

    $findings = $check->run();
    expect($findings[0]->severity->value)->toBe('fail')
        ->and($findings[0]->fix)->not->toBeNull()
        ->and($findings[1]->severity->value)->toBe('warn')
        ->and($findings[1]->fix)->toBeNull();

    ($findings[0]->fix->apply)();

    expect($check->run()[0]->severity->value)->toBe('pass');
});
