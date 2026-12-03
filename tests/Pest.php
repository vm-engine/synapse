<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\File;
use Tests\Support\Dashboard\AdminOnlyStat;
use Tests\Support\Dashboard\BrokenStat;
use Tests\Support\Dashboard\NoteComponent;
use Tests\Support\Dashboard\NoteWidget;
use Tests\Support\Dashboard\RecentOrders;
use Tests\Support\Dashboard\ReportsOnlyStat;
use Tests\Support\Dashboard\RevenueStat;
use Tests\Support\Dashboard\StatusChart;
use Tests\TestCase;
use VmEngine\Synapse\Contracts\ConfigTenant;
use VmEngine\Synapse\Contracts\ResourceAuthorizer;
use VmEngine\Synapse\Dashboard\DashboardLayouts;
use VmEngine\Synapse\Dashboard\DashboardResolver;
use VmEngine\Synapse\Dashboard\Widget;
use VmEngine\Synapse\Dashboard\WidgetRegistry;
use VmEngine\Synapse\Livewire\DashboardBoard;
use VmEngine\Synapse\Livewire\DashboardWidgetHost;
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

/** Fixture class => widget code, all declared by the "shop" module. */
const DASHBOARD_FIXTURE_CODES = [
    RevenueStat::class => 'revenue',
    StatusChart::class => 'status',
    RecentOrders::class => 'recent',
    AdminOnlyStat::class => 'admin_only',
    BrokenStat::class => 'broken',
    ReportsOnlyStat::class => 'reports_only',
    NoteWidget::class => 'note',
];

/**
 * Register a fixture widget under module "shop" and its mapped code.
 *
 * @param  class-string<Widget>  $class
 * @param  array<string, mixed>  $overrides
 */
function registerShopWidget(WidgetRegistry $registry, string $class, array $overrides = []): void
{
    $registry->register($class, 'shop', DASHBOARD_FIXTURE_CODES[$class], $overrides);
}

/**
 * Bind a widget registry (and a resolver whose acl check is $access) for the test, and register the
 * dashboard Livewire aliases the view provider registers in a real host.
 *
 * @param  list<class-string<Widget>>  $widgets
 * @param  (Closure(?string): bool)|null  $access
 */
function bindDashboard(array $widgets, ?Closure $access = null): void
{
    $registry = new WidgetRegistry;
    foreach ($widgets as $widget) {
        registerShopWidget($registry, $widget);
    }

    app()->instance(WidgetRegistry::class, $registry);
    app()->instance(
        DashboardResolver::class,
        new DashboardResolver($registry, new DashboardLayouts, $access ?? fn (?string $acl): bool => true),
    );

    Livewire\Livewire::component('synapse-dashboard-board', DashboardBoard::class);
    Livewire\Livewire::component('synapse-dashboard-widget', DashboardWidgetHost::class);
    Livewire\Livewire::component('shop-note', NoteComponent::class);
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
