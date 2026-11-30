<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use VmEngine\Synapse\ProdAudit\Checks\RobotsTxtCheck;
use VmEngine\Synapse\ProdAudit\FileBackup;

beforeEach(fn () => $this->sandbox = prodAuditSandbox());
afterEach(fn () => File::deleteDirectory($this->sandbox));

it('passes an allow-all robots.txt', function () {
    file_put_contents("{$this->sandbox}/public/robots.txt", "User-agent: *\nDisallow:\n");

    expect((new RobotsTxtCheck(new FileBackup))->run()[0]->severity->value)->toBe('pass');
});

it('warns when robots.txt is missing', function () {
    expect((new RobotsTxtCheck(new FileBackup))->run()[0]->severity->value)->toBe('warn');
});

it('fails on disallowed paths and the fix empties them, keeping the other lines, with a backup', function () {
    $path = "{$this->sandbox}/public/robots.txt";
    file_put_contents($path, "User-agent: *\nDisallow: /backend\nDisallow: /\nSitemap: https://x.test/sitemap.xml\n");
    $check = new RobotsTxtCheck(new FileBackup);

    $finding = $check->run()[0];
    expect($finding->severity->value)->toBe('fail')->and($finding->message)->toContain('2');

    ($finding->fix->apply)();

    expect(file_get_contents($path))->toBe("User-agent: *\nDisallow:\nSitemap: https://x.test/sitemap.xml\n")
        ->and(glob("{$path}.bak-*"))->toHaveCount(1)
        ->and($check->run()[0]->severity->value)->toBe('pass');
});

it('adds a User-agent group when the file only had Disallow lines', function () {
    expect(RobotsTxtCheck::emptied("Disallow: /x\n"))->toBe("User-agent: *\nDisallow:\n");
});
