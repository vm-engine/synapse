<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->originalBasePath = base_path();
    $this->sandbox = sys_get_temp_dir().'/synapse-apex-warning-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->sandbox);
    app()->setBasePath($this->sandbox);

    foreach ([resource_path('css'), resource_path('js'), base_path('synapps/resources/css'), base_path('synapps/resources/js'),
        base_path('synapps/resources/themes/default/css'), base_path('synapps/resources/themes/default/js')] as $dir) {
        File::makeDirectory($dir, 0755, true, true);
    }
    config(['synapps.apps.themes.active' => 'default']);
});

afterEach(function () {
    app()->setBasePath($this->originalBasePath);
    File::deleteDirectory($this->sandbox);
});

it('warns to install apexcharts when synapse-components.js is reinstalled without it', function () {
    $this->artisan('synapps:patch', ['object' => ['layouts'], '--force' => true])
        ->expectsOutputToContain('npm install')
        ->assertSuccessful();
});

it('stays quiet when apexcharts is installed', function () {
    File::makeDirectory(base_path('node_modules/apexcharts'), 0755, true, true);

    $this->artisan('synapps:patch', ['object' => ['layouts'], '--force' => true])
        ->doesntExpectOutputToContain('npm install')
        ->assertSuccessful();
});

it('declares apexcharts in package.json when it is missing', function () {
    File::put(base_path('package.json'), json_encode(['dependencies' => ['flatpickr' => '^4.6.13']]));

    $this->artisan('synapps:patch', ['object' => ['layouts'], '--force' => true])->assertSuccessful();

    expect(json_decode(File::get(base_path('package.json')), true)['dependencies'])->toHaveKey('apexcharts', '^7.8');
});

it('leaves a declared apexcharts version alone', function () {
    File::put(base_path('package.json'), json_encode(['dependencies' => ['apexcharts' => '^7.9']]));

    $this->artisan('synapps:patch', ['object' => ['layouts'], '--force' => true])->assertSuccessful();

    expect(json_decode(File::get(base_path('package.json')), true)['dependencies']['apexcharts'])->toBe('^7.9');
});
