<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Robots;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One robots rule from module.json: a single matcher (exact url, wildcard path, route name or
 * regex) and the directives it sends. Validation lives here so the registry and
 * `synapps:module:validate` share it.
 */
final readonly class RobotsRule
{
    public const MATCHERS = ['url', 'path', 'route', 'regex'];

    public const MAX_REGEX_LENGTH = 200;

    private const KEYS = ['url', 'path', 'route', 'regex', 'noindex', 'nofollow'];

    private function __construct(
        public string $type,
        public string $value,
        public bool $noindex,
        public bool $nofollow,
    ) {}

    /**
     * What is wrong with a raw rule, as short messages; empty when it is valid.
     *
     * @param  array<array-key, mixed>  $raw
     * @return list<string>
     */
    public static function problems(array $raw): array
    {
        $problems = [];

        foreach (array_diff(array_keys($raw), self::KEYS) as $key) {
            $problems[] = "unknown key \"{$key}\"";
        }

        $given = array_values(array_filter(self::MATCHERS, fn (string $matcher): bool => array_key_exists($matcher, $raw)));

        if ($given === []) {
            $problems[] = 'needs one of url, path, route or regex';
        } elseif (count($given) > 1) {
            $problems[] = 'use only one of url, path, route and regex (found '.implode(', ', $given).')';
        }

        foreach ($given as $matcher) {
            $problem = self::matcherProblem($matcher, $raw[$matcher]);

            if ($problem !== null) {
                $problems[] = $problem;
            }
        }

        foreach (['noindex', 'nofollow'] as $directive) {
            if (array_key_exists($directive, $raw) && ! is_bool($raw[$directive])) {
                $problems[] = "\"{$directive}\" must be true or false";
            }
        }

        if (($raw['noindex'] ?? false) !== true && ($raw['nofollow'] ?? false) !== true) {
            $problems[] = 'sets neither noindex nor nofollow to true';
        }

        return $problems;
    }

    /**
     * Build a rule from a raw one that problems() accepted.
     *
     * @param  array<array-key, mixed>  $raw
     */
    public static function from(array $raw): self
    {
        foreach (self::MATCHERS as $matcher) {
            if (array_key_exists($matcher, $raw)) {
                return new self($matcher, (string) $raw[$matcher], ($raw['noindex'] ?? false) === true, ($raw['nofollow'] ?? false) === true);
            }
        }

        throw new InvalidArgumentException('A robots rule needs a matcher; check problems() first.');
    }

    /**
     * Whether the rule matches a request. null means a regex could not be evaluated for this path
     * (for example invalid UTF-8): the caller fails closed (treats it as a match) and reports it.
     */
    public function matches(string $path, ?string $routeName): ?bool
    {
        return match ($this->type) {
            'url' => rtrim($path, '/') === rtrim($this->value, '/'),
            'path' => Str::is($this->value, $path),
            'route' => $routeName !== null && Str::is($this->value, $routeName),
            default => $this->matchesRegex($path),
        };
    }

    private function matchesRegex(string $path): ?bool
    {
        $result = preg_match(self::delimited($this->value), $path);

        return $result === false ? null : $result === 1;
    }

    /** A control character as the delimiter, so a pattern can contain any printable character (a slash and a hash included). */
    private static function delimited(string $pattern): string
    {
        return "\x01".$pattern."\x01u";
    }

    private static function matcherProblem(string $matcher, mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return "\"{$matcher}\" must be a non-empty string";
        }

        if (in_array($matcher, ['url', 'path'], true) && ! str_starts_with($value, '/')) {
            return "\"{$matcher}\" must start with \"/\"";
        }

        if ($matcher === 'regex') {
            if (strlen($value) > self::MAX_REGEX_LENGTH) {
                return '"regex" is longer than '.self::MAX_REGEX_LENGTH.' characters';
            }

            // Silenced on purpose: an invalid pattern raises a warning, and returning false is the answer we want.
            if (@preg_match(self::delimited($value), '') === false) {
                return '"regex" is not a valid pattern';
            }
        }

        return null;
    }
}
