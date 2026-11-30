<?php

declare(strict_types=1);

use VmEngine\Synapse\ProdAudit\Checks\WebServerCheck;

function webServerCheck(?array $probe, array $signals = []): WebServerCheck
{
    return new WebServerCheck(fn (string $url): ?array => $probe, fn (): array => $signals);
}

beforeEach(fn () => config(['app.url' => 'https://x.test']));

it('passes when http redirects to https', function () {
    $findings = webServerCheck(['status' => 301, 'location' => 'https://x.test/', 'server' => 'nginx'])->run();

    expect($findings[0]->severity->value)->toBe('pass');
});

it('fails with the snippet of the server named in the Server header', function () {
    $finding = webServerCheck(['status' => 200, 'location' => null, 'server' => 'nginx/1.27'])->run()[0];

    expect($finding->severity->value)->toBe('fail')
        ->and($finding->hint)->toContain('Detected: nginx')->toContain('return 301 https://')
        ->and($finding->hint)->not->toContain('RewriteRule');
});

it('falls back to local signals when the header says nothing', function () {
    $finding = webServerCheck(['status' => 200, 'location' => null, 'server' => null], ['apache'])->run()[0];

    expect($finding->hint)->toContain('Detected: apache')->toContain('RewriteRule');
});

it('treats litespeed as apache and prints every snippet when nothing is detected', function () {
    expect(webServerCheck(['status' => 200, 'location' => null, 'server' => 'LiteSpeed'])->run()[0]->hint)->toContain('Detected: apache');

    $hint = webServerCheck(['status' => 200, 'location' => null, 'server' => null])->run()[0]->hint;
    expect($hint)->toContain('RewriteRule')->toContain('return 301 https://')->toContain('Caddy');
});

it('warns instead of failing when the probe cannot reach the app', function () {
    $finding = webServerCheck(null, ['nginx'])->run()[0];

    expect($finding->severity->value)->toBe('warn')->and($finding->hint)->toContain('return 301 https://');
});

it('warns when APP_URL is empty', function () {
    config(['app.url' => '']);

    expect(webServerCheck(null)->run()[0]->severity->value)->toBe('warn');
});
