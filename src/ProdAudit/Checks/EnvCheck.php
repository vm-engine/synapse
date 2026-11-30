<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit\Checks;

use VmEngine\Synapse\ProdAudit\Check;
use VmEngine\Synapse\ProdAudit\EnvFile;
use VmEngine\Synapse\ProdAudit\Finding;
use VmEngine\Synapse\ProdAudit\Fix;

/** APP_ENV, APP_DEBUG, APP_URL and APP_KEY. Reads .env when present, else the running config. */
final class EnvCheck implements Check
{
    public function __construct(private readonly EnvFile $env) {}

    public function name(): string
    {
        return 'Environment (.env)';
    }

    public function run(): array
    {
        $findings = [];

        if (! $this->env->exists()) {
            $findings[] = Finding::warn('No .env file: checking the running config, fixes are unavailable.');
        }

        $rules = [
            ['APP_ENV', 'app.env', fn (string $v): bool => $v === 'production', fn (): string => 'production', 'APP_ENV is not production'],
            ['APP_DEBUG', 'app.debug', fn (string $v): bool => in_array(strtolower($v), ['false', '0'], true), fn (): string => 'false', 'APP_DEBUG is not false'],
            ['APP_URL', 'app.url', fn (string $v): bool => str_starts_with($v, 'https://'), fn (string $v): ?string => str_starts_with($v, 'http://') ? 'https://'.substr($v, 7) : null, 'APP_URL does not use https://'],
        ];

        foreach ($rules as [$key, $configKey, $isOk, $target, $message]) {
            $value = $this->value($key, $configKey);

            if ($isOk($value)) {
                $findings[] = Finding::pass("{$key} is set for production");

                continue;
            }

            $new = $this->env->exists() ? $target($value) : null;
            $findings[] = Finding::fail(
                $message,
                $new === null ? null : new Fix("Set {$key}={$new} in .env", fn () => $this->env->set($key, $new)),
            );
        }

        $findings[] = $this->value('APP_KEY', 'app.key') === ''
            ? Finding::fail('APP_KEY is empty', hint: 'Run php artisan key:generate yourself: it invalidates existing sessions and encrypted data, so it is never done automatically.')
            : Finding::pass('APP_KEY is set');

        return $findings;
    }

    private function value(string $key, string $configKey): string
    {
        $fromFile = $this->env->get($key);

        if ($fromFile !== null) {
            return $fromFile;
        }

        $config = config($configKey);

        return is_bool($config) ? ($config ? 'true' : 'false') : (string) $config;
    }
}
