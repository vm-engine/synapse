<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use VmEngine\Synapse\Contracts\ConfigTenant;
use VmEngine\Synapse\Contracts\ResourceAuthorizer;
use VmEngine\Synapse\Robots\RobotsRules;
use VmEngine\Synapse\SynapseViewServiceProvider;
use VmEngine\Synapse\Theme\ThemeTokens;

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

/**
 * A ThemeTokens reading temp files: `$theme` is the theme.json "tokens" value, `$override` the
 * content of theme.token.json; null means the file does not exist. With $bind it also replaces the
 * container singleton, so ThemeService sees it.
 *
 * @param  array<string, mixed>|null  $theme
 * @param  array<string, mixed>|null  $override
 */
function fakeThemeTokens(?array $theme = null, ?array $override = null, bool $bind = false): ThemeTokens
{
    static $dirs = [];

    if ($dirs === []) {
        register_shutdown_function(function () use (&$dirs): void {
            foreach ($dirs as $dir) {
                File::deleteDirectory($dir);
            }
        });
    }

    $dir = sys_get_temp_dir().'/synapse-tokens-'.bin2hex(random_bytes(6));
    mkdir($dir);
    $dirs[] = $dir;

    $themeFile = $dir.'/theme.json';
    $overrideFile = $dir.'/theme.token.json';

    if ($theme !== null) {
        file_put_contents($themeFile, json_encode(['id' => 'test', 'tokens' => $theme]));
    }

    if ($override !== null) {
        file_put_contents($overrideFile, json_encode($override));
    }

    $tokens = new ThemeTokens(fn (): string => $themeFile, fn (): string => $overrideFile);

    if ($bind) {
        app()->instance(ThemeTokens::class, $tokens);
    }

    return $tokens;
}

/**
 * Bind a RobotsRules built from these module.json "robots" rules (as module "shop").
 *
 * @param  list<array<string, mixed>>  $rules
 */
function fakeRobotsRules(array $rules): RobotsRules
{
    $registry = new RobotsRules;
    $registry->loadFromConfig(['shop' => ['robots' => $rules]]);
    app()->instance(RobotsRules::class, $registry);

    return $registry;
}

/**
 * A throwaway project root for ProdAudit tests: base, public and storage paths all point into it,
 * so nothing touches the shared testbench skeleton. Delete it in afterEach().
 */
function prodAuditSandbox(): string
{
    $dir = sys_get_temp_dir().'/prod-audit-'.bin2hex(random_bytes(4));

    foreach (['public', 'storage/logs', 'synapps/modules'] as $sub) {
        mkdir("{$dir}/{$sub}", 0777, true);
    }

    app()->setBasePath($dir);
    app()->usePublicPath("{$dir}/public");
    app()->useStoragePath("{$dir}/storage");

    return $dir;
}
