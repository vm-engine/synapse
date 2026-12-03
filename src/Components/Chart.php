<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * An apexcharts chart (Alpine: synapseChart in synapse-components.js, imported lazily). Donut and pie
 * take a flat number list; line and bar take [['name' => .., 'data' => [..]]] plus x-axis labels.
 */
class Chart extends Component
{
    /** @var list<string> */
    private const TYPES = ['donut', 'pie', 'line', 'bar'];

    /**
     * @param  array<int, mixed>  $series
     * @param  list<string>  $labels
     */
    public function __construct(
        public string $id,
        public string $type = 'bar',
        public array $series = [],
        public array $labels = [],
        public int $height = 280,
    ) {
        if (! in_array($this->type, self::TYPES, true)) {
            $this->type = 'bar';
        }

        $this->height = max(120, min(800, $this->height));
    }

    /** @return array{type: string, series: array<int, mixed>, labels: list<string>, height: int} */
    public function config(): array
    {
        return ['type' => $this->type, 'series' => $this->series, 'labels' => $this->labels, 'height' => $this->height];
    }

    public function hasData(): bool
    {
        $values = [];

        foreach ($this->series as $entry) {
            array_push($values, ...(is_array($entry) ? (array) ($entry['data'] ?? []) : [$entry]));
        }

        return array_filter($values, fn (mixed $value): bool => is_numeric($value) && (float) $value !== 0.0) !== [];
    }

    public function render(): View
    {
        return view('synapse::components.chart');
    }
}
