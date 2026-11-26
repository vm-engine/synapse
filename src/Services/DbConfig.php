<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Services;

use Illuminate\Support\Facades\Schema;
use Throwable;
use VmEngine\Synapse\Contracts\ConfigTenant;
use VmEngine\Synapse\Models\Config;

/**
 * The database key/value store behind dbconf().
 *
 * Inside a tenant (the bound ConfigTenant answers an id) a value comes from the tenant's own row,
 * then the central row (tenant_id 0), then the default; writes go to the tenant's row.
 * `central: true` always uses the central row. Without tenancy, or before the tenant_id migration
 * has run, everything is central exactly as before. A failing tenant resolver reads central
 * (reported once) but refuses to write, so a broken tenant context never overwrites a central value.
 */
class DbConfig
{
    /** @var array<int, array<string, array<string, mixed>>> tenant (0 = central) => group => key => stored value (null = no row) */
    private array $cache = [];

    private ?bool $tenantColumn = null;

    private bool $resolverFailureReported = false;

    public function get(string $group, string $key, mixed $default = null, bool $force = false, bool $central = false): mixed
    {
        $tenant = $this->scope($central, writing: false);

        if ($force || ! array_key_exists($key, $this->cache[$tenant][$group] ?? [])) {
            $this->cache[$tenant][$group][$key] = $this->fetch($group, $key, $tenant);
        }

        return $this->cache[$tenant][$group][$key] ?? $default;
    }

    public function set(string $group, string $key, mixed $value, ?string $label = null, bool $central = false): mixed
    {
        $tenant = $this->scope($central, writing: true);
        $data = ['value' => $value];

        if ($label !== null) {
            $data['label'] = $label;
        }

        Config::updateOrCreate($this->row($group, $key, $tenant), $data);

        $this->forgetCached($group, $key);
        $this->cache[$tenant][$group][$key] = $value;

        return $value;
    }

    /** Delete the current scope's row: inside a tenant that puts the tenant back on the central value. */
    public function forget(string $group, string $key, bool $central = false): void
    {
        Config::query()->where($this->row($group, $key, $this->scope($central, writing: true)))->delete();

        $this->forgetCached($group, $key);
    }

    /** Whether the current scope (the tenant, or central) has its own row; false while the tenant resolver fails. */
    public function hasOwn(string $group, string $key, bool $central = false): bool
    {
        try {
            $tenant = $this->scope($central, writing: true);
        } catch (Throwable) {
            return false;
        }

        return Config::query()->where($this->row($group, $key, $tenant))->exists();
    }

    /** The tenant dbconf() reads for, or null in the central context. */
    public function tenantId(): ?int
    {
        $tenant = $this->scope(false, writing: false);

        return $tenant === 0 ? null : $tenant;
    }

    private function fetch(string $group, string $key, int $tenant): mixed
    {
        $query = Config::query()->where('group', $group)->where('key', $key);

        if (! $this->hasTenantColumn()) {
            return $query->value('value');
        }

        if ($tenant === 0) {
            return $query->where('tenant_id', 0)->value('value');
        }

        // The tenant's own row wins; a tenant row holding NULL counts as not set.
        return $query->whereIn('tenant_id', [$tenant, 0])->whereNotNull('value')->orderByDesc('tenant_id')->value('value');
    }

    /** The tenant whose rows to use, 0 for central. */
    private function scope(bool $central, bool $writing): int
    {
        if ($central || ! $this->hasTenantColumn()) {
            return 0;
        }

        try {
            $tenant = app(ConfigTenant::class)->id();
        } catch (Throwable $exception) {
            if ($writing) {
                throw $exception;
            }

            if (! $this->resolverFailureReported) {
                $this->resolverFailureReported = true;
                report($exception);
            }

            return 0;
        }

        return $tenant !== null && $tenant > 0 ? $tenant : 0;
    }

    /** @return array<string, int|string> the unique-index columns of one row */
    private function row(string $group, string $key, int $tenant): array
    {
        return $this->hasTenantColumn()
            ? ['group' => $group, 'key' => $key, 'tenant_id' => $tenant]
            : ['group' => $group, 'key' => $key];
    }

    private function forgetCached(string $group, string $key): void
    {
        foreach (array_keys($this->cache) as $tenant) {
            unset($this->cache[$tenant][$group][$key]);
        }
    }

    private function hasTenantColumn(): bool
    {
        return $this->tenantColumn ??= Schema::hasColumn((new Config)->getTable(), 'tenant_id');
    }
}
