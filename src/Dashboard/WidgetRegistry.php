<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Dashboard;

/** Every module's widgets (module.json "widgets"), validated on registration. */
final class WidgetRegistry
{
    /** A widget's module and code are snake_case. */
    private const SEGMENT = '/^[a-z][a-z0-9_]*$/';

    /** Dashboard names are slugs: lowercase letters, digits, underscore and hyphen. */
    private const DASHBOARD = '/^[a-z][a-z0-9_-]*$/';

    /** "module.code", as written in apps.json. */
    private const CODE = '/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/';

    /** What module.json may set per widget, on top of the class defaults. */
    private const OVERRIDES = ['label', 'size', 'order', 'dashboards', 'acl'];

    /** What apps.json may set per widget (acl stays a module.json / class decision). */
    private const APPS_OVERRIDES = ['label', 'size'];

    /** @var array<string, Widget> id => widget, in registration order */
    private array $widgets = [];

    /** @var array<string, list<string>> dashboard => widget ids apps.json lists for it, in order */
    private array $limits = [];

    /** @var list<array{dashboard: string, code: string}> */
    private array $unknown = [];

    /** @var array<string, int> module id => module.json "widget_order" (lower comes first, default 100) */
    private array $moduleOrders = [];

    /** @param  array<string, mixed>  $overrides  module.json settings for this widget */
    public function register(string $class, string $module, string $code, array $overrides = []): void
    {
        if (! class_exists($class)) {
            throw InvalidWidgetException::for($class, 'class not found (is the module autoloaded?)');
        }

        if (! is_subclass_of($class, Widget::class)) {
            throw InvalidWidgetException::for($class, 'must extend '.Widget::class);
        }

        $unknown = array_diff(array_keys($overrides), self::OVERRIDES);
        if ($unknown !== []) {
            throw InvalidWidgetException::for($class, 'unknown setting "'.reset($unknown).'" (allowed: '.implode(', ', self::OVERRIDES).')');
        }

        /** @var array{label?: string, size?: string, order?: int, dashboards?: list<string>, acl?: string|null} $overrides */
        $this->registerInstance((new $class)->define($module, $code, $overrides));
    }

    /** Register a defined widget, or replace it when the same class registers the same id again. */
    public function registerInstance(Widget $widget): void
    {
        $this->validate($widget);

        $this->widgets[$widget->id()] = $widget;
    }

    /** @param  array<array-key, mixed>  $modules  the compiled `synapps.modules` config */
    public function loadFromConfig(array $modules): void
    {
        foreach ($modules as $key => $module) {
            if (! is_array($module) || ! isset($module['widgets'])) {
                continue;
            }

            $id = (string) ($module['id'] ?? $key);
            $widgets = $module['widgets'];

            if (! is_array($widgets) || ($widgets !== [] && array_is_list($widgets))) {
                throw InvalidWidgetException::for($id, 'module.json "widgets" must be a keyed object: { "<code>": "<class>" | { "class": "<class>", ... } }');
            }

            if (isset($module['widget_order'])) {
                if (! is_int($module['widget_order'])) {
                    throw InvalidWidgetException::for($id, 'module.json "widget_order" must be an integer');
                }

                $this->moduleOrders[$id] = $module['widget_order'];
            }

            foreach ($widgets as $code => $declaration) {
                $settings = is_array($declaration) ? $declaration : ['class' => $declaration];
                $class = $settings['class'] ?? null;
                unset($settings['class']);

                if (! is_string($class) || $class === '') {
                    throw InvalidWidgetException::for($id.'.'.$code, 'a widget declaration needs a "class"');
                }

                $this->register($class, $id, (string) $code, $settings);
            }
        }
    }

    /**
     * Apply apps.json "dashboard": per dashboard, the widget codes it shows. A non-empty list is
     * authoritative for that dashboard; entries are "module.code" or {"code", "label"?, "size"?}.
     *
     * @param  array<array-key, mixed>  $config
     */
    public function limitDashboards(array $config): void
    {
        $this->limits = [];
        $this->unknown = [];

        foreach ($config as $dashboard => $entries) {
            $name = (string) $dashboard;
            if (preg_match(self::DASHBOARD, $name) !== 1) {
                throw InvalidWidgetException::for('apps.json dashboard', "dashboard \"{$name}\" must be lowercase letters, digits, underscore or hyphen");
            }

            if (! is_array($entries)) {
                throw InvalidWidgetException::for("apps.json dashboard.{$name}", 'must be a list of widget codes');
            }

            foreach ($entries as $entry) {
                $settings = is_array($entry) ? $entry : ['code' => $entry];
                $code = $settings['code'] ?? null;
                unset($settings['code']);

                if (! is_string($code) || preg_match(self::CODE, $code) !== 1) {
                    throw InvalidWidgetException::for("apps.json dashboard.{$name}", 'each entry needs a "module.code" code');
                }

                $illegal = array_diff(array_keys($settings), self::APPS_OVERRIDES);
                if ($illegal !== []) {
                    throw InvalidWidgetException::for("apps.json dashboard.{$name}", 'cannot override "'.reset($illegal).'" here (allowed: '.implode(', ', self::APPS_OVERRIDES).'; acl is set in module.json only)');
                }

                $widget = $this->widgets[$code] ?? null;
                if ($widget === null) {
                    $this->unknown[] = ['dashboard' => $name, 'code' => $code];

                    continue;
                }

                $this->assertOverrides($widget, $settings);
                /** @var array{label?: string, size?: string} $settings */
                $widget->withOverrides($settings);
                $this->limits[$name][] = $code;
            }
        }
    }

    /** @return list<array{dashboard: string, code: string}> apps.json codes no module declares */
    public function unknownCodes(): array
    {
        return $this->unknown;
    }

    /** @return array<string, Widget> */
    public function all(): array
    {
        return $this->widgets;
    }

    public function find(string $id): ?Widget
    {
        return $this->widgets[$id] ?? null;
    }

    /** @return list<Widget> the widgets of one dashboard: apps.json list order when it lists any, else by module order, then widget order, then id */
    public function forDashboard(string $dashboard): array
    {
        if (($this->limits[$dashboard] ?? []) !== []) {
            return array_values(array_map(fn (string $id): Widget => $this->widgets[$id], array_unique($this->limits[$dashboard])));
        }

        $widgets = array_values(array_filter($this->widgets, fn (Widget $widget): bool => in_array($dashboard, $widget->shownDashboards(), true)));

        usort($widgets, fn (Widget $a, Widget $b): int => [$this->moduleOrders[$a->module()] ?? 100, $a->module(), $a->shownOrder(), $a->id()]
            <=> [$this->moduleOrders[$b->module()] ?? 100, $b->module(), $b->shownOrder(), $b->id()]);

        return $widgets;
    }

    /** @return list<string> every dashboard name a widget appears on, sorted */
    public function dashboards(): array
    {
        $names = array_keys($this->limits);
        foreach ($this->widgets as $widget) {
            array_push($names, ...$widget->shownDashboards());
        }

        $names = array_values(array_unique(array_map('strval', $names)));
        sort($names);

        return $names;
    }

    private function validate(Widget $widget): void
    {
        $class = $widget::class;

        foreach ([$widget->module(), $widget->code()] as $segment) {
            if (preg_match(self::SEGMENT, $segment) !== 1) {
                throw InvalidWidgetException::for($class, "\"{$segment}\" must be snake_case (the module id and the widget code form the widget id)");
            }
        }

        $existing = $this->widgets[$widget->id()] ?? null;
        if ($existing !== null && $existing::class !== $class) {
            throw InvalidWidgetException::for($class, "\"{$widget->id()}\" is already declared by ".$existing::class);
        }

        $this->assertOverrides($widget, []);

        if ($widget instanceof ChartWidget && ! in_array($widget->type(), ChartWidget::TYPES, true)) {
            throw InvalidWidgetException::for($class, "chart type \"{$widget->type()}\" must be one of ".implode(', ', ChartWidget::TYPES));
        }
    }

    /**
     * Check the widget's settings (class defaults plus module.json), and $extra (apps.json) before it is applied.
     *
     * @param  array<string, mixed>  $extra
     */
    private function assertOverrides(Widget $widget, array $extra): void
    {
        $class = $widget::class;
        $size = $extra['size'] ?? $widget->shownSize();
        $label = $extra['label'] ?? $widget->shownLabel();

        if (! is_string($size) || ! in_array($size, Widget::SIZES, true)) {
            throw InvalidWidgetException::for($class, 'size "'.(is_scalar($size) ? $size : gettype($size)).'" must be one of '.implode(', ', Widget::SIZES));
        }

        if (! is_string($label) || $label === '') {
            throw InvalidWidgetException::for($class, 'label must be a non-empty string');
        }

        $dashboards = $widget->shownDashboards();
        if ($dashboards === []) {
            throw InvalidWidgetException::for($class, 'dashboards must name at least one dashboard');
        }

        foreach ($dashboards as $dashboard) {
            if (preg_match(self::DASHBOARD, $dashboard) !== 1) {
                throw InvalidWidgetException::for($class, "dashboard \"{$dashboard}\" must be lowercase letters, digits, underscore or hyphen");
            }
        }

        if ($widget->shownAcl() === '') {
            throw InvalidWidgetException::for($class, 'acl must be null or a non-empty permission');
        }
    }
}
