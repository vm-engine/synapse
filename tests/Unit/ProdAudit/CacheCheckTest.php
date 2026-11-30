<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use VmEngine\Synapse\ProdAudit\Checks\CacheCheck;

it('passes when nothing is missing', function () {
    expect((new CacheCheck(missing: fn (): array => []))->run()[0]->severity->value)->toBe('pass');
});

it('warns with one fix that runs optimize', function () {
    $ran = false;
    $check = new CacheCheck(missing: fn (): array => ['config', 'routes'], optimize: function () use (&$ran): void {
        $ran = true;
    });

    $finding = $check->run()[0];

    expect($finding->severity->value)->toBe('warn')
        ->and($finding->message)->toBe('Not cached: config, routes')
        ->and($finding->fix->description)->toBe('Run php artisan optimize');

    ($finding->fix->apply)();

    expect($ran)->toBeTrue();
});

it('detects uncached config, routes and events in a plain testbench app', function () {
    $message = (new CacheCheck)->run()[0]->message;

    expect($message)->toContain('config')->toContain('routes')->toContain('events');
});

it('sees caches written after it first looked (Laravel memoises its own *IsCached flags)', function () {
    $sandbox = prodAuditSandbox();
    mkdir("{$sandbox}/bootstrap/cache", 0777, true);
    $check = new CacheCheck;

    expect($check->run()[0]->message)->toContain('config')->toContain('routes')->toContain('events');

    foreach (['config.php', 'routes-v7.php', 'events.php'] as $file) {
        file_put_contents("{$sandbox}/bootstrap/cache/{$file}", '<?php return [];');
    }

    $message = $check->run()[0]->message;

    expect($message)->not->toMatch('/Not cached:.*\b(config|routes|events)\b/');

    File::deleteDirectory($sandbox);
});
