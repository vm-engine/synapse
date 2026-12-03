<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Dashboard;

/** One metric, shown with <x-synapse-stat-tile>. */
abstract class StatWidget extends Widget
{
    abstract public function value(): string|int|float|null;

    public function icon(): string
    {
        return 'ph ph-chart-bar';
    }

    public function color(): string
    {
        return 'gray';
    }

    public function sublabel(): ?string
    {
        return null;
    }

    public function href(): ?string
    {
        return null;
    }

    public function size(): string
    {
        return 'sm';
    }

    final public function view(): string
    {
        return 'synapse::dashboard.stat';
    }

    final public function data(): array
    {
        $value = $this->value();

        return [
            'label' => $this->shownLabel(),
            'icon' => $this->icon(),
            'color' => $this->color(),
            'value' => match (true) {
                $value === null => '-',
                is_string($value) => $value,
                default => number_format($value, is_int($value) ? 0 : 2),
            },
            'sublabel' => $this->sublabel(),
            'href' => $this->href(),
        ];
    }
}
