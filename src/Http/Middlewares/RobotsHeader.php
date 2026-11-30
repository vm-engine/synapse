<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Http\Middlewares;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use VmEngine\Synapse\Robots\Robots;
use VmEngine\Synapse\Robots\RobotsRules;

/**
 * Sends one X-Robots-Tag built from the matching module.json robots rules and the flags page code
 * set through robots(). It runs after the route resolved, so route-name rules work, and it leaves
 * the response alone when nothing is restricted or when the app is not running in production.
 */
class RobotsHeader
{
    /** Directives that take a parameter after a colon; such a value is not a user-agent prefix. */
    private const PARAMETER_DIRECTIVES = ['unavailable_after', 'max-snippet', 'max-image-preview', 'max-video-preview'];

    public function __construct(private readonly RobotsRules $rules, private readonly Robots $robots) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Crawler directives only matter on the live site. Local, testing and staging send nothing,
        // whatever the rules and robots() say; the rules still load, so validation is unchanged.
        if (! app()->environment('production')) {
            return $response;
        }

        $resolved = $this->rules->resolve($request);
        $noindex = $resolved['noindex'] || $this->robots->isNoindex();
        $nofollow = $resolved['nofollow'] || $this->robots->isNofollow();

        if ($noindex || $nofollow) {
            $this->apply($response, $noindex, $nofollow);
        }

        return $response;
    }

    private function apply(Response $response, bool $noindex, bool $nofollow): void
    {
        $values = array_map(strval(...), $response->headers->all('x-robots-tag'));

        foreach ($values as $index => $value) {
            if ($this->isQualified($value)) {
                continue;
            }

            $present = array_map(fn (string $token): string => strtolower(trim($token)), explode(',', $value));
            $covered = in_array('none', $present, true);
            $missing = array_filter([
                $noindex && ! $covered && ! in_array('noindex', $present, true) ? 'noindex' : null,
                $nofollow && ! $covered && ! in_array('nofollow', $present, true) ? 'nofollow' : null,
            ]);

            if ($missing !== []) {
                $values[$index] = trim($value) === '' ? implode(', ', $missing) : rtrim($value, ', ').', '.implode(', ', $missing);
                $response->headers->set('X-Robots-Tag', $values);
            }

            return;
        }

        $values[] = implode(', ', array_filter([$noindex ? 'noindex' : null, $nofollow ? 'nofollow' : null]));
        $response->headers->set('X-Robots-Tag', $values);
    }

    /**
     * "googlebot: noindex" targets one crawler and is left alone, wherever it sits in the value: a
     * token appended after it would end up under that crawler. "unavailable_after: …" is no qualifier,
     * and a name has to start with a letter, so the "15" in a date's "15:00:00" is not mistaken for one.
     */
    private function isQualified(string $value): bool
    {
        preg_match_all('/(?:^|,)\s*([a-z][\w-]*)\s*:/i', $value, $matches);

        foreach ($matches[1] as $name) {
            if (! in_array(strtolower($name), self::PARAMETER_DIRECTIVES, true)) {
                return true;
            }
        }

        return false;
    }
}
