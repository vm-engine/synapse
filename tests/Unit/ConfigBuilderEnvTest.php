<?php

declare(strict_types=1);

use VmEngine\Synapse\Services\ConfigGenerator\Builder;

it('resolves env:: values from .env when the config is cached', function (): void {
    $directory = sys_get_temp_dir().'/synapse-env-'.uniqid();
    mkdir($directory);
    file_put_contents($directory.'/'.app()->environmentFile(), "SYNAPSE_CACHED_ENV_PROBE=from-env-file\n");
    $original = app()->environmentPath();
    app()->useEnvironmentPath($directory);
    // What a cached config looks like to Laravel: it skips loading .env at boot.
    app()->instance('config_loaded_from_cache', true);

    $builder = (new ReflectionClass(Builder::class))->newInstanceWithoutConstructor();
    $config = new ReflectionProperty($builder, 'config');
    $config->setValue($builder, ['token' => 'env::SYNAPSE_CACHED_ENV_PROBE']);
    (new ReflectionMethod($builder, 'fetchEnvValues'))->invoke($builder);

    app()->useEnvironmentPath($original);
    app()->forgetInstance('config_loaded_from_cache');
    unlink($directory.'/'.app()->environmentFile());
    rmdir($directory);

    expect($config->getValue($builder))->toBe(['token' => 'from-env-file']);
});
