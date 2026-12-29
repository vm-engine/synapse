<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->originalBasePath = $this->app->basePath();
    // The space checks that both paths stay quoted
    $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'synapse link '.uniqid();

    File::makeDirectory($this->root.'/synapps/resources/views/errors', 0755, true);
    File::makeDirectory($this->root.'/resources/views', 0755, true);
    File::put($this->root.'/synapps/resources/views/errors/404.blade.php', 'custom 404');

    $this->app->setBasePath($this->root);
});

afterEach(function () {
    $this->app->setBasePath($this->originalBasePath);

    $link = $this->root.'/resources/views/errors';
    // Drop the link itself first so cleanup never follows it into the target
    PHP_OS_FAMILY === 'Windows' ? @rmdir($link) : @unlink($link);
    File::deleteDirectory($this->root);
});

test('links resources/views/errors to the synapps error views, and relinks on a second run', function () {
    $this->artisan('synapps:link-errors')->assertExitCode(0);
    $this->artisan('synapps:link-errors')->assertExitCode(0);

    expect(File::get($this->root.'/resources/views/errors/404.blade.php'))->toBe('custom 404')
        ->and(File::exists($this->root.'/synapps/resources/views/errors/404.blade.php'))->toBeTrue();
});
