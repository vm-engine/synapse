<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Dashboard;

use Illuminate\Support\Str;
use LogicException;

/**
 * A dashboard widget, declared in module.json "widgets" under a code. Extend one of the kinds
 * (StatWidget, ListWidget, ChartWidget, CustomWidget); they provide view() and data(). The methods
 * below are class defaults; settings in module.json / apps.json override them (see the shown*() accessors).
 */
abstract class Widget
{
    /** The fixed grid spans a widget can take; users reorder widgets but never resize them. */
    public const SIZES = ['sm', 'md', 'lg', 'full'];

    private ?string $module = null;

    private ?string $code = null;

    /** @var array{label?: string, size?: string, order?: int, dashboards?: list<string>, acl?: string|null} */
    private array $overrides = [];

    /**
     * Give the widget its identity and its module.json settings. Called by the registry, which is the
     * only place a widget gets its module and code (module.json "widgets": { "<code>": { "class": ... } }).
     *
     * @param  array{label?: string, size?: string, order?: int, dashboards?: list<string>, acl?: string|null}  $overrides
     */
    final public function define(string $module, string $code, array $overrides = []): static
    {
        $this->module = $module;
        $this->code = $code;
        $this->overrides = $overrides;

        return $this;
    }

    /**
     * Layer more overrides on top of the current ones (apps.json over module.json).
     *
     * @param  array{label?: string, size?: string, order?: int, dashboards?: list<string>, acl?: string|null}  $overrides
     */
    final public function withOverrides(array $overrides): static
    {
        $this->overrides = array_replace($this->overrides, $overrides);

        return $this;
    }

    /** "shop.revenue": the id saved in layouts, used by the registry and apps.json. */
    final public function id(): string
    {
        return $this->module().'.'.$this->code();
    }

    final public function module(): string
    {
        return $this->module ?? throw new LogicException(static::class.' is not defined: register it through the WidgetRegistry (module.json "widgets").');
    }

    final public function code(): string
    {
        return $this->code ?? throw new LogicException(static::class.' is not defined: register it through the WidgetRegistry (module.json "widgets").');
    }

    final public function shownLabel(): string
    {
        return $this->overrides['label'] ?? $this->label();
    }

    /** @return list<string> */
    final public function shownDashboards(): array
    {
        return $this->overrides['dashboards'] ?? $this->dashboards();
    }

    final public function shownAcl(): ?string
    {
        return array_key_exists('acl', $this->overrides) ? $this->overrides['acl'] : $this->acl();
    }

    final public function shownOrder(): int
    {
        return $this->overrides['order'] ?? $this->order();
    }

    final public function shownSize(): string
    {
        return $this->overrides['size'] ?? $this->size();
    }

    public function label(): string
    {
        return Str::headline($this->code());
    }

    /** @return list<string> the dashboards this widget appears on */
    public function dashboards(): array
    {
        return ['home'];
    }

    /** A permission checked through can_access() when an auth package provides it; null shows it to everyone. */
    public function acl(): ?string
    {
        return null;
    }

    /** Default position: lower comes first. */
    public function order(): int
    {
        return 100;
    }

    /** One of SIZES. */
    public function size(): string
    {
        return 'md';
    }

    /** The Blade view that renders this kind, e.g. "synapse::dashboard.stat". */
    abstract public function view(): string;

    /** @return array<string, mixed> the variables for view() */
    abstract public function data(): array;
}
