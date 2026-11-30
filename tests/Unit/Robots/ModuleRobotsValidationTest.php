<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use VmEngine\Synapse\Services\Module\ModuleValidator;

beforeEach(function () {
    $this->manifestDir = sys_get_temp_dir().'/synapse-robots-'.bin2hex(random_bytes(6));
    mkdir($this->manifestDir);
});

afterEach(function () {
    File::deleteDirectory($this->manifestDir);
});

/** @param  array<string, mixed>  $extra */
function robotsManifest(string $dir, array $extra): string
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

it('accepts valid robots rules', function () {
    $report = (new ModuleValidator)->validate(robotsManifest($this->manifestDir, ['robots' => [
        ['url' => '/search', 'noindex' => true],
        ['path' => '/tag/*', 'nofollow' => true],
        ['route' => 'shop.cart.*', 'noindex' => true, 'nofollow' => true],
        ['regex' => '^/draft/\d+$', 'noindex' => true],
    ]]));

    expect($report->errors)->toBe([])
        ->and($report->warnings)->toBe([])
        ->and(collect($report->notices)->pluck('path'))->not->toContain('/robots');
});

it('warns about each problem of a rule, naming the rule', function (array $rule, string $problem) {
    $report = (new ModuleValidator)->validate(robotsManifest($this->manifestDir, ['robots' => [['url' => '/ok', 'noindex' => true], $rule]]));

    expect($report->errors)->toBe([])
        ->and(collect($report->warnings)->pluck('path')->unique()->values()->all())->toBe(['/robots/1'])
        ->and(collect($report->warnings)->pluck('message')->implode(' '))->toContain($problem);
})->with([
    'no matcher' => [['noindex' => true], 'needs one of url, path, route or regex'],
    'two matchers' => [['url' => '/a', 'path' => '/b/*', 'noindex' => true], 'use only one of'],
    'no directive' => [['url' => '/a'], 'neither noindex nor nofollow'],
    'path without slash' => [['path' => 'tag/*', 'noindex' => true], 'must start with "/"'],
    'bad regex' => [['regex' => '([a-z', 'noindex' => true], 'not a valid pattern'],
    'long regex' => [['regex' => str_repeat('a', 201), 'noindex' => true], 'longer than 200'],
    'not boolean' => [['url' => '/a', 'noindex' => 'yes'], 'must be true or false'],
    'unknown key' => [['url' => '/a', 'noindex' => true, 'index' => false], 'unknown key "index"'],
]);

it('warns when a rule is not an object', function () {
    $report = (new ModuleValidator)->validate(robotsManifest($this->manifestDir, ['robots' => ['/search']]));

    expect(collect($report->warnings)->pluck('message')->implode(' '))->toContain('must be an object');
});

it('rejects a robots value that is not a list', function () {
    $report = (new ModuleValidator)->validate(robotsManifest($this->manifestDir, ['robots' => 'nope']));

    expect(collect($report->errors)->pluck('path'))->toContain('/robots');
});
