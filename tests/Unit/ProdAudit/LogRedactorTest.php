<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use VmEngine\Synapse\ProdAudit\LogRedactor;

beforeEach(fn () => $this->sandbox = prodAuditSandbox());
afterEach(fn () => File::deleteDirectory($this->sandbox));

it('redacts credentials but leaves ordinary lines alone', function (string $line, string $expected) {
    expect((new LogRedactor)->redactLine($line))->toBe($expected);
})->with([
    'password kv' => ['login failed password=hunter2 for bob', 'login failed password=[REDACTED] for bob'],
    'json password' => ['{"user":"bob","password":"hunter2"}', '{"user":"bob","password":"[REDACTED]"}'],
    'bearer' => ['Authorization: Bearer abc.DEF-123', 'Authorization: [REDACTED] [REDACTED]'],
    'api key' => ['x-api-key: sk_live_123', 'x-api-key: [REDACTED]'],
    'app key' => ['key base64:'.str_repeat('A', 43).'= leaked', 'key [REDACTED] leaked'],
    'session cookie' => ['Cookie: laravel_session=eyJabc123; other=1', 'Cookie: laravel_session=[REDACTED]; other=1'],
    'luhn card' => ['card 4111 1111 1111 1111 declined', 'card [REDACTED] declined'],
    'plain line' => ['[2026-11-30 09:21:00] production.INFO: User bob logged in', '[2026-11-30 09:21:00] production.INFO: User bob logged in'],
    'bypass is not pass' => ['bypass=1', 'bypass=1'],
    'non-luhn digits' => ['order 1764489600000 created', 'order 1764489600000 created'],
]);

it('is idempotent', function () {
    $once = (new LogRedactor)->redactLine('Authorization: Bearer abc password=x');

    expect((new LogRedactor)->redactLine($once))->toBe($once);
});

it('counts and redacts a file in place, keeping its permissions', function () {
    $path = "{$this->sandbox}/storage/logs/laravel.log";
    file_put_contents($path, "ok line\npassword=hunter2\nanother ok\ntoken: abc123\n");
    chmod($path, 0664);
    $redactor = new LogRedactor;

    expect($redactor->countAffectedLines($path))->toBe(2)
        ->and($redactor->redactFile($path))->toBe(2)
        ->and(file_get_contents($path))->toBe("ok line\npassword=[REDACTED]\nanother ok\ntoken: [REDACTED]\n")
        ->and(fileperms($path) & 0777)->toBe(0664)
        ->and($redactor->countAffectedLines($path))->toBe(0)
        ->and(glob("{$path}*"))->toHaveCount(1);
})->skipOnWindows(); // needs Unix file permissions or symlinks
