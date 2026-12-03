<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Dashboard;

/** An apexcharts chart: donut / pie take a flat number list, line / bar take [['name' => .., 'data' => [..]]]. */
abstract class ChartWidget extends Widget
{
    public const TYPES = ['donut', 'pie', 'line', 'bar'];

    /** One of TYPES. */
    abstract public function type(): string;

    /** @return list<int|float>|list<array{name: string, data: list<int|float>}> */
    abstract public function series(): array;

    /** @return list<string> slice names (donut / pie) or x-axis categories (line / bar) */
    public function labels(): array
    {
        return [];
    }

    public function height(): int
    {
        return 280;
    }

    final public function view(): string
    {
        return 'synapse::dashboard.chart';
    }

    final public function data(): array
    {
        return [
            'label' => $this->shownLabel(),
            'id' => $this->id(),
            'type' => $this->type(),
            'series' => $this->series(),
            'labels' => $this->labels(),
            'height' => $this->height(),
        ];
    }
}
