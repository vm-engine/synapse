<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Tests\Support\Settings\ShopSettings;
use VmEngine\Synapse\Services\Module\ModuleValidator;

beforeEach(function () {
    $this->manifestDir = sys_get_temp_dir().'/synapse-settings-'.bin2hex(random_bytes(6));
    mkdir($this->manifestDir);
});

afterEach(function () {
    File::deleteDirectory($this->manifestDir);
});

/** @param  array<string, mixed>  $extra */
function settingsManifest(string $dir, array $extra): string
{
    file_put_contents($dir.'/module.json', json_encode(array_merge([
        'contract' => 2,
        'id' => 'shop',
        'id_case' => ['snake' => 'shop', 'pascal' => 'Shop', 'slug' => 'shop', 'studly' => 'shop'],
        'name' => 'Shop',
        'version' => '1.0.0',
        'url_prefix' => 'shop',
        'dependencies' => ['npm' => new stdClass, 'composer' => new stdClass],
    ], $extra)));

    return $dir.'/module.json';
}

/** @return array<string, array<string, int|string>> */
function settingsAclBlock(): array
{
    return ['settings' => ['label' => 'Settings', 'create' => 0, 'read' => 1, 'update' => 1, 'delete' => 0]];
}

it('accepts settings classes with a settings acl block', function () {
    $report = (new ModuleValidator)->validate(settingsManifest($this->manifestDir, ['settings' => [ShopSettings::class], 'acl' => settingsAclBlock()]));

    expect($report->errors)->toBe([])
        ->and($report->warnings)->toBe([]);
});

it('warns when module.json has no settings acl block', function () {
    $report = (new ModuleValidator)->validate(settingsManifest($this->manifestDir, ['settings' => [ShopSettings::class]]));

    expect(collect($report->warnings)->pluck('message')->implode(' '))->toContain('"settings" block in "acl"');
});

it('warns about a settings class that cannot be loaded', function () {
    $report = (new ModuleValidator)->validate(settingsManifest($this->manifestDir, ['settings' => ['Nope\\Missing'], 'acl' => settingsAclBlock()]));

    expect(collect($report->warnings)->pluck('message')->implode(' '))->toContain('not found');
});

it('warns when a settings class belongs to another module', function () {
    $report = (new ModuleValidator)->validate(settingsManifest($this->manifestDir, [
        'id' => 'blog',
        'id_case' => ['snake' => 'blog', 'pascal' => 'Blog', 'slug' => 'blog', 'studly' => 'blog'],
        'name' => 'Blog',
        'url_prefix' => 'blog',
        'settings' => [ShopSettings::class],
        'acl' => settingsAclBlock(),
    ]));

    expect(collect($report->warnings)->pluck('message')->implode(' '))->toContain('module() returns "shop"');
});

it('rejects a settings value that is not a list', function () {
    $report = (new ModuleValidator)->validate(settingsManifest($this->manifestDir, ['settings' => 'nope']));

    expect(collect($report->errors)->pluck('path'))->toContain('/settings');
});
