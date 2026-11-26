<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Settings;

use InvalidArgumentException;
use VmEngine\Synapse\Resources\Field;

/** Every module's Settings classes (module.json "settings"), validated on registration. */
final class SettingsRegistry
{
    /** Field types a setting can have; relation types need a model, which settings do not have. */
    public const FIELD_TYPES = ['text', 'textarea', 'number', 'select', 'date', 'toggle'];

    /** module(), key() and field names form the dbconf() key: snake_case, no dots. */
    private const SEGMENT = '/^[a-z][a-z0-9_]*$/';

    /** @var array<string, Settings> prefix => settings, in registration order */
    private array $groups = [];

    /** @var array<string, array{settings: Settings, field: Field, feature: bool}> full key => declaration */
    private array $keys = [];

    public function register(string $class): void
    {
        if (! class_exists($class)) {
            throw InvalidSettingsException::for($class, 'class not found (is the module autoloaded?)');
        }

        if (! is_subclass_of($class, Settings::class)) {
            throw InvalidSettingsException::for($class, 'must extend '.Settings::class);
        }

        $this->registerInstance(new $class);
    }

    /** Register a declaration, or replace it when the same class registers again. */
    public function registerInstance(Settings $settings): void
    {
        $prefix = $settings::prefix();
        $keys = $this->validate($settings);

        $this->keys = array_filter($this->keys, fn (array $entry): bool => $prefix !== $entry['settings']::prefix()) + $keys;
        $this->groups[$prefix] = $settings;
    }

    /** @param  array<array-key, mixed>  $modules  the compiled `synapps.modules` config */
    public function loadFromConfig(array $modules): void
    {
        foreach ($modules as $module) {
            $classes = is_array($module) ? ($module['settings'] ?? []) : [];

            foreach (is_array($classes) ? $classes : [] as $class) {
                $this->register((string) $class);
            }
        }
    }

    public function hasModule(string $module): bool
    {
        return $this->forModule($module) !== [];
    }

    /** @return list<string> ids of the modules that declare settings */
    public function modules(): array
    {
        return array_values(array_unique(array_map(fn (Settings $settings): string => $settings::module(), array_values($this->groups))));
    }

    /** @return list<Settings> */
    public function forModule(string $module): array
    {
        return array_values(array_filter($this->groups, fn (Settings $settings): bool => $settings::module() === $module));
    }

    /**
     * @return array{settings: Settings, field: Field, feature: bool}
     *
     * @throws InvalidArgumentException for a key no Settings class declares
     */
    public function entry(string $key): array
    {
        return $this->keys[$key] ?? throw new InvalidArgumentException("\"{$key}\" is not a declared setting or feature; read untyped values with dbconf().");
    }

    /** A declared key's typed value, setting or feature: tenant-aware through dbconf(), else the field default. */
    public function typed(string $key, bool $central = false): mixed
    {
        return SettingValue::cast($this->entry($key)['field'], dbconf($key, null, false, $central));
    }

    /** setting(): a declared setting's typed value. */
    public function value(string $key, bool $central = false): mixed
    {
        if ($this->entry($key)['feature']) {
            throw new InvalidArgumentException("\"{$key}\" is a feature; read it with feature().");
        }

        return $this->typed($key, $central);
    }

    /** feature(): whether a declared feature flag is on. */
    public function enabled(string $key, bool $central = false): bool
    {
        if (! $this->entry($key)['feature']) {
            throw new InvalidArgumentException("\"{$key}\" is a setting; read it with setting().");
        }

        return $this->typed($key, $central) === true;
    }

    /** @return array<string, array{settings: Settings, field: Field, feature: bool}> */
    private function validate(Settings $settings): array
    {
        $class = $settings::class;
        $prefix = $settings::prefix();

        foreach ([$settings::module(), $settings::key()] as $segment) {
            if ($segment !== null && preg_match(self::SEGMENT, $segment) !== 1) {
                throw InvalidSettingsException::for($class, "\"{$segment}\" must be snake_case without dots (module() and key() form the dbconf() key)");
            }
        }

        if (isset($this->groups[$prefix]) && $class !== $this->groups[$prefix]::class) {
            throw InvalidSettingsException::for($class, "\"{$prefix}\" is already declared by ".$this->groups[$prefix]::class);
        }

        $keys = [];
        $declared = [
            ...array_map(fn (Field $field): array => [$field, false], $settings->fields()),
            ...array_map(fn (Field $field): array => [$field, true], $settings->features()),
        ];

        foreach ($declared as [$field, $feature]) {
            $key = $prefix.'.'.$field->name;
            $reason = match (true) {
                preg_match(self::SEGMENT, $field->name) !== 1 => "field \"{$field->name}\" must be snake_case without dots",
                isset($keys[$key]) => "\"{$field->name}\" is declared twice (fields and features share one key space)",
                ! in_array($field->type, self::FIELD_TYPES, true) => "\"{$field->name}\" is a {$field->type} field; settings allow ".implode(', ', self::FIELD_TYPES),
                $feature && $field->type !== 'toggle' => "feature \"{$field->name}\" must be a toggle",
                $field->lacksOptions() => "select \"{$field->name}\" needs options",
                default => null,
            };

            if ($reason !== null) {
                throw InvalidSettingsException::for($class, $reason);
            }

            $keys[$key] = ['settings' => $settings, 'field' => $field, 'feature' => $feature];
        }

        if ($keys === []) {
            throw InvalidSettingsException::for($class, 'declares no fields or features');
        }

        return $keys;
    }
}
