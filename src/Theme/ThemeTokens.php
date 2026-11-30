<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Theme;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The active theme's tokens: its theme.json "tokens" key as the defaults, overridden by
 * synapps/config/theme.token.json. Everything is validated; an invalid value is skipped and
 * reported, never thrown, so a bad token can not break a page.
 *
 * Shape (both files; theme.token.json is the "tokens" object itself):
 *   brand / accent: { base: "#rrggbb", dark: "#rrggbb", shades: { "600": "#rrggbb" } }
 *   gradients:      { primary: "linear-gradient(...)", blue: { light: "...", dark: "..." } }
 * An override that gives a colour a "base" replaces that colour's theme entry entirely.
 */
final class ThemeTokens
{
    /** @var array<string, list<int>> */
    private const COLORS = ['brand' => ColorScale::BRAND_STEPS, 'accent' => ColorScale::ACCENT_STEPS];

    private ?string $stamp = null;

    /** @var array{light: array<string, string>, dark: array<string, string>} */
    private array $resolved = ['light' => [], 'dark' => []];

    /** @var list<string> */
    private array $problems = [];

    /**
     * @param  Closure(): string  $themeJson  path of the active theme's theme.json
     * @param  Closure(): string  $overrideJson  path of synapps/config/theme.token.json
     */
    public function __construct(private readonly Closure $themeJson, private readonly Closure $overrideJson) {}

    /** The CSS to put in a <style> element, or '' when no tokens are configured. */
    public function css(): string
    {
        $this->load();

        return TokenCss::render($this->resolved['light'], $this->resolved['dark']);
    }

    /** @return array{light: array<string, string>, dark: array<string, string>} CSS variable => value */
    public function resolved(): array
    {
        $this->load();

        return $this->resolved;
    }

    /** @return list<string> */
    public function problems(): array
    {
        $this->load();

        return $this->problems;
    }

    /** Re-resolve only when one of the two files changed (modification time or size). */
    private function load(): void
    {
        $paths = [($this->themeJson)(), ($this->overrideJson)()];
        $stamp = implode('|', array_map(
            fn (string $path): string => $path.':'.(is_file($path) ? filemtime($path).'.'.filesize($path) : '-'),
            $paths,
        ));

        if ($stamp === $this->stamp) {
            return;
        }

        $this->stamp = $stamp;
        $this->problems = [];

        $theme = $this->sanitize($this->read($paths[0], 'theme.json', 'tokens'), 'theme.json');
        $override = $this->sanitize($this->read($paths[1], 'theme.token.json', null), 'theme.token.json');
        $this->resolved = $this->build($this->merge($theme, $override));
        $this->reportProblems();
    }

    /** One warning per problem, once per file change, not once per request. */
    private function reportProblems(): void
    {
        if ($this->problems === [] || ! $this->firstReportOfThisStamp()) {
            return;
        }

        foreach ($this->problems as $problem) {
            Log::warning('[synapse] theme tokens: '.$problem);
        }
    }

    /**
     * php-fpm builds a new instance per request, so the memo alone would log every request; a cache
     * marker keyed on the files' stamp (it expires after a day, so a lasting problem is logged daily).
     * A cache that fails (not migrated yet, store down) must not hide the warning, so it logs instead.
     */
    private function firstReportOfThisStamp(): bool
    {
        try {
            return Cache::add('synapse:theme-tokens:reported:'.md5((string) $this->stamp), true, now()->addDay());
        } catch (Throwable) {
            return true;
        }
    }

    /** @return array<array-key, mixed> */
    private function read(string $path, string $name, ?string $key): array
    {
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        if (! is_array($data)) {
            $this->problems[] = "{$name} is not valid JSON";

            return [];
        }

        $tokens = $key === null ? $data : ($data[$key] ?? []);

        if (! is_array($tokens)) {
            $this->problems[] = "{$name}: \"{$key}\" must be an object";

            return [];
        }

        return $tokens;
    }

    /**
     * Keep only valid values, normalised.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitize(array $data, string $source): array
    {
        $out = [];

        foreach (self::COLORS as $color => $steps) {
            if (! array_key_exists($color, $data)) {
                continue;
            }

            if (! is_array($data[$color])) {
                $this->problems[] = "{$source}: {$color} must be an object";

                continue;
            }

            $entry = $this->sanitizeColor($color, $steps, $data[$color], $source);

            if ($entry !== []) {
                $out[$color] = $entry;
            }
        }

        if (array_key_exists('gradients', $data)) {
            $gradients = $this->sanitizeGradients($data['gradients'], $source);

            if ($gradients !== []) {
                $out['gradients'] = $gradients;
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $steps
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>
     */
    private function sanitizeColor(string $color, array $steps, array $raw, string $source): array
    {
        $entry = [];

        foreach (['base', 'dark'] as $key) {
            if (! array_key_exists($key, $raw)) {
                continue;
            }

            $hex = ColorScale::normalizeHex($raw[$key]);

            if ($hex === null) {
                $this->problems[] = "{$source}: {$color}.{$key} is not a #rgb or #rrggbb colour";
            } else {
                $entry[$key] = $hex;
            }
        }

        foreach (is_array($raw['shades'] ?? null) ? $raw['shades'] : [] as $step => $value) {
            $hex = ColorScale::normalizeHex($value);

            if (! in_array($step, $steps, true) && ! in_array((string) $step, array_map('strval', $steps), true)) {
                $this->problems[] = "{$source}: {$color}.shades.{$step} is not a step of this scale (".implode(', ', $steps).')';
            } elseif ($hex === null) {
                $this->problems[] = "{$source}: {$color}.shades.{$step} is not a #rgb or #rrggbb colour";
            } else {
                $entry['shades'][(int) $step] = $hex;
            }
        }

        return $entry;
    }

    /** @return array<string, array<string, string>> */
    private function sanitizeGradients(mixed $raw, string $source): array
    {
        if (! is_array($raw)) {
            $this->problems[] = "{$source}: gradients must be an object";

            return [];
        }

        $out = [];

        foreach ($raw as $name => $value) {
            if (preg_match('/^[a-z][a-z0-9-]*$/D', (string) $name) !== 1) {
                $this->problems[] = "{$source}: gradient name \"{$name}\" must be lowercase letters, digits and hyphens";

                continue;
            }

            foreach (is_array($value) ? $value : ['light' => $value] as $mode => $css) {
                if (! in_array($mode, ['light', 'dark'], true)) {
                    $this->problems[] = "{$source}: gradients.{$name}.{$mode} must be light or dark";
                } elseif (! is_string($css) || ! $this->validGradient($css)) {
                    $this->problems[] = "{$source}: gradients.{$name}.{$mode} is not a safe linear-gradient() or radial-gradient()";
                } else {
                    $out[(string) $name][$mode] = $css;
                }
            }
        }

        return $out;
    }

    /** A plain gradient function: no braces, semicolons, tags, quotes, urls or unbalanced parentheses. */
    private function validGradient(string $css): bool
    {
        return strlen($css) <= 300
            && preg_match('/^(?:linear|radial)-gradient\([#a-zA-Z0-9 ,.%()+\/-]+\)$/D', $css) === 1
            && preg_match('/url\s*\(/i', $css) !== 1
            && substr_count($css, '(') === substr_count($css, ')');
    }

    /**
     * @param  array<string, mixed>  $theme
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function merge(array $theme, array $override): array
    {
        $out = $theme;

        foreach (array_keys(self::COLORS) as $color) {
            $given = $override[$color] ?? null;

            if (! is_array($given)) {
                continue;
            }

            if (isset($given['base'])) {
                $out[$color] = $given;

                continue;
            }

            if (isset($given['dark'])) {
                $out[$color]['dark'] = $given['dark'];
            }

            if (isset($given['shades'])) {
                $out[$color]['shades'] = $given['shades'] + ($out[$color]['shades'] ?? []);
            }
        }

        foreach ($override['gradients'] ?? [] as $name => $modes) {
            $out['gradients'][$name] = array_replace($out['gradients'][$name] ?? [], $modes);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $tokens
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    private function build(array $tokens): array
    {
        $light = [];
        $dark = [];

        foreach (self::COLORS as $color => $steps) {
            $entry = $tokens[$color] ?? null;

            if (! is_array($entry)) {
                continue;
            }

            $scale = isset($entry['base']) ? ColorScale::generate($entry['base'], $steps) : [];

            foreach ($entry['shades'] ?? [] as $step => $hex) {
                $scale[$step] = $hex;
            }

            ksort($scale);

            foreach ($scale as $step => $hex) {
                $light["--color-{$color}-{$step}"] = $hex;
            }

            foreach (isset($entry['dark']) ? ColorScale::generate($entry['dark'], $steps) : [] as $step => $hex) {
                $dark["--color-{$color}-{$step}"] = $hex;
            }
        }

        foreach ($tokens['gradients'] ?? [] as $name => $modes) {
            $variable = $name === 'primary' ? '--color-gradient' : "--color-gradient-{$name}";

            if (isset($modes['light'])) {
                $light[$variable] = $modes['light'];
            }

            if (isset($modes['dark'])) {
                $dark[$variable] = $modes['dark'];
            }
        }

        return ['light' => $light, 'dark' => $dark];
    }
}
