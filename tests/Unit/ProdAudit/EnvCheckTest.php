<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use VmEngine\Synapse\ProdAudit\Checks\EnvCheck;
use VmEngine\Synapse\ProdAudit\EnvFile;
use VmEngine\Synapse\ProdAudit\FileBackup;
use VmEngine\Synapse\ProdAudit\Severity;

beforeEach(fn () => $this->sandbox = prodAuditSandbox());
afterEach(fn () => File::deleteDirectory($this->sandbox));

function envCheckFor(string $sandbox, ?string $env): EnvCheck
{
    if ($env !== null) {
        file_put_contents("{$sandbox}/.env", $env);
    }

    return new EnvCheck(new EnvFile("{$sandbox}/.env", new FileBackup));
}

/** @return list<string> */
function severities(array $findings): array
{
    return array_map(fn ($finding) => $finding->severity->value, $findings);
}

it('passes a production env', function () {
    $env = "APP_ENV=production\nAPP_DEBUG=false\nAPP_URL=https://x.test\nAPP_KEY=base64:abc\n";

    expect(severities(envCheckFor($this->sandbox, $env)->run()))->toBe(['pass', 'pass', 'pass', 'pass']);
});

it('fails each wrong key and offers a fix for the first three', function () {
    $findings = envCheckFor($this->sandbox, "APP_ENV=local\nAPP_DEBUG=true\nAPP_URL=http://x.test\nAPP_KEY=base64:abc\n")->run();

    expect(severities($findings))->toBe(['fail', 'fail', 'fail', 'pass'])
        ->and($findings[0]->fix)->not->toBeNull()
        ->and($findings[1]->fix)->not->toBeNull()
        ->and($findings[2]->fix->description)->toContain('https://x.test');
});

it('is clean after the fixes are applied, and applying them again changes nothing', function () {
    $check = envCheckFor($this->sandbox, "APP_ENV=local\nAPP_DEBUG=true\nAPP_URL=http://x.test\nAPP_KEY=base64:abc\n");

    foreach ($check->run() as $finding) {
        $finding->fix !== null && ($finding->fix->apply)();
    }

    expect(severities($check->run()))->toBe(['pass', 'pass', 'pass', 'pass']);
});

it('never fixes a non-http APP_URL or regenerates an empty APP_KEY', function () {
    $findings = envCheckFor($this->sandbox, "APP_ENV=production\nAPP_DEBUG=false\nAPP_URL=\nAPP_KEY=\n")->run();

    expect($findings[2]->severity)->toBe(Severity::Fail)
        ->and($findings[2]->fix)->toBeNull()
        ->and($findings[3]->severity)->toBe(Severity::Fail)
        ->and($findings[3]->fix)->toBeNull()
        ->and($findings[3]->hint)->toContain('key:generate');
});

it('checks the running config and warns when there is no .env file', function () {
    config(['app.env' => 'production', 'app.debug' => false, 'app.url' => 'https://x.test', 'app.key' => 'base64:abc']);

    $findings = envCheckFor($this->sandbox, null)->run();

    expect(severities($findings))->toBe(['warn', 'pass', 'pass', 'pass', 'pass'])
        ->and($findings[0]->message)->toContain('No .env file');
});
