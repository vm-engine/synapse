<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Robots;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Log;

/**
 * Every module's robots rules (module.json "robots"). An invalid rule is skipped and logged once,
 * never thrown: a mistake here must not take a site down, and `synapps:module:validate` reports it.
 */
final class RobotsRules
{
    /** @var list<RobotsRule> */
    private array $rules = [];

    /** @var list<string> */
    private array $problems = [];

    /** @var array<string, true> regexes already reported as failing */
    private array $reported = [];

    /** @param  array<array-key, mixed>  $modules  the compiled `synapps.modules` config */
    public function loadFromConfig(array $modules): void
    {
        foreach ($modules as $id => $module) {
            $rules = is_array($module) ? ($module['robots'] ?? []) : [];

            if (! is_array($rules)) {
                $this->problem("{$id}.robots: must be a list of rules");

                continue;
            }

            foreach (array_values($rules) as $index => $raw) {
                $problems = is_array($raw) ? RobotsRule::problems($raw) : ['must be an object'];

                foreach ($problems as $problem) {
                    $this->problem("{$id}.robots[{$index}]: {$problem}");
                }

                if ($problems === [] && is_array($raw)) {
                    $this->rules[] = RobotsRule::from($raw);
                }
            }
        }
    }

    /** @return list<string> */
    public function problems(): array
    {
        return $this->problems;
    }

    /**
     * What the rules say about this request, every matching rule merged (the most restrictive wins).
     *
     * @return array{noindex: bool, nofollow: bool}
     */
    public function resolve(Request $request): array
    {
        $path = '/'.ltrim($request->decodedPath(), '/');
        $route = $request->route();
        $routeName = $route instanceof Route ? $route->getName() : null;
        $noindex = false;
        $nofollow = false;

        foreach ($this->rules as $rule) {
            $matched = $rule->matches($path, $routeName);

            if ($matched === null) {
                $this->reportOnce($rule);
            }

            // null (a regex that could not be evaluated) fails closed: a restriction that can't be checked still applies.
            if ($matched !== false) {
                $noindex = $noindex || $rule->noindex;
                $nofollow = $nofollow || $rule->nofollow;
            }
        }

        return ['noindex' => $noindex, 'nofollow' => $nofollow];
    }

    private function problem(string $message): void
    {
        $this->problems[] = $message;
        Log::warning('[synapse] robots: '.$message);
    }

    private function reportOnce(RobotsRule $rule): void
    {
        if (! isset($this->reported[$rule->value])) {
            $this->reported[$rule->value] = true;
            Log::warning("[synapse] robots: regex \"{$rule->value}\" could not be evaluated for a request and was treated as a match");
        }
    }
}
