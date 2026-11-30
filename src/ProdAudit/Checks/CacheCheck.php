<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit\Checks;

use Closure;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use VmEngine\Synapse\ProdAudit\Check;
use VmEngine\Synapse\ProdAudit\Finding;
use VmEngine\Synapse\ProdAudit\Fix;

/** Runs last so `optimize` caches the already-fixed .env. Both seams are injectable for tests. */
final class CacheCheck implements Check
{
    /**
     * @param  (Closure(): list<string>)|null  $missing
     * @param  (Closure(): void)|null  $optimize
     */
    public function __construct(private readonly ?Closure $missing = null, private readonly ?Closure $optimize = null) {}

    public function name(): string
    {
        return 'Caches';
    }

    public function run(): array
    {
        $missing = $this->missing !== null ? ($this->missing)() : $this->detectMissing();

        if ($missing === []) {
            return [Finding::pass('config, routes, events and views are cached')];
        }

        return [Finding::warn(
            'Not cached: '.implode(', ', $missing),
            new Fix('Run php artisan optimize', $this->optimize ?? function (): void {
                if (Artisan::call('optimize') !== 0) {
                    throw new RuntimeException('optimize failed: '.trim(Artisan::output()));
                }
            }),
        )];
    }

    /**
     * Looks at the cache files themselves: the app's configurationIsCached() / routesAreCached() /
     * eventsAreCached() memoise their first answer, so they would not see what `optimize` just wrote.
     *
     * @return list<string>
     */
    private function detectMissing(): array
    {
        $missing = [];

        if (! is_file(app()->getCachedConfigPath())) {
            $missing[] = 'config';
        }

        if (! is_file(app()->getCachedRoutesPath())) {
            $missing[] = 'routes';
        }

        if (! is_file(app()->getCachedEventsPath())) {
            $missing[] = 'events';
        }

        if ((glob(rtrim((string) config('view.compiled'), '/').'/*.php') ?: []) === []) {
            $missing[] = 'views';
        }

        return $missing;
    }
}
