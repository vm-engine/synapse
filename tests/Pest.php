<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Tests\TestCase;
use VmEngine\Synapse\Contracts\ConfigTenant;
use VmEngine\Synapse\Contracts\ResourceAuthorizer;
use VmEngine\Synapse\SynapseViewServiceProvider;

/*
|--------------------------------------------------------------------------
| Pest Configuration
|--------------------------------------------------------------------------
|
| Configure Pest to use Orchestra Testbench for Laravel package testing.
|
*/

uses(TestCase::class)->in('Feature', 'Unit');

/**
 * Register every x-synapse-* Blade component exactly as SynapseViewServiceProvider does (that
 * provider does not boot in isolated package tests).
 */
function registerSynapseComponents(): void
{
    $method = new ReflectionMethod(SynapseViewServiceProvider::class, 'registerSynapseComponents');
    $method->invoke(new SynapseViewServiceProvider(app()));
}

/**
 * Bind a ResourceAuthorizer for the test: true/false for every action, or a callback that
 * receives the action name.
 *
 * @param  bool|Closure(string): bool  $allow
 */
function authorizeResources(bool|Closure $allow = true): void
{
    app()->instance(ResourceAuthorizer::class, new class($allow) implements ResourceAuthorizer
    {
        /** @param  bool|Closure(string): bool  $allow */
        public function __construct(private readonly bool|Closure $allow) {}

        public function allows(VmEngine\Synapse\Resources\Resource $resource, string $action, ?Model $record = null): bool
        {
            return is_bool($this->allow) ? $this->allow : ($this->allow)($action);
        }
    });
}

/**
 * Enable the opt-in searchable feature for a test by running its migration.
 */
function setUpSearchable(): void
{
    test()->artisan('migrate', [
        '--path' => realpath(__DIR__.'/../database/migrations/searchable'),
        '--realpath' => true,
    ])->assertExitCode(0);
}

/**
 * Make dbconf() see a tenant: an id, null for the central context, or a Throwable to act like a
 * broken tenancy package.
 */
function actAsConfigTenant(int|Throwable|null $tenant): void
{
    app()->instance(ConfigTenant::class, new class($tenant) implements ConfigTenant
    {
        public function __construct(private readonly int|Throwable|null $tenant) {}

        public function id(): ?int
        {
            if ($this->tenant instanceof Throwable) {
                throw $this->tenant;
            }

            return $this->tenant;
        }
    });
}

/**
 * Log in a user whose can() answers the settings permissions: true/false for all, or a callback
 * that receives the ability (e.g. "shop.settings.update"). Like synapps-auth, it overrides can().
 *
 * @param  bool|Closure(string): bool  $allow
 */
function actAsSettingsUser(bool|Closure $allow = true): void
{
    $user = new class extends User
    {
        /** @var bool|Closure(string): bool */
        public static bool|Closure $allow = true;

        public function can($abilities, $arguments = []): bool
        {
            return is_bool(self::$allow) ? self::$allow : (self::$allow)((string) $abilities);
        }
    };
    $user::$allow = $allow;

    test()->actingAs($user);
}
