<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

beforeEach(fn () => registerSynapseComponents());

it('renders a chart host driven by synapseChart with its config', function () {
    $html = Blade::render('<x-synapse-chart id="status" type="donut" :series="[3, 5]" :labels="[\'Open\', \'Closed\']" :height="300" />');

    expect($html)->toContain('x-data="synapseChart(')
        ->toContain('&quot;type&quot;:&quot;donut&quot;')
        ->toContain('x-ref="host"')
        ->toContain('wire:ignore');
});

it('falls back to a bar chart for an unknown type and clamps the height', function () {
    $html = Blade::render('<x-synapse-chart id="x" type="radar" :series="[[\'name\' => \'A\', \'data\' => [1]]]" :height="5000" />');

    expect($html)->toContain('&quot;type&quot;:&quot;bar&quot;')->toContain('&quot;height&quot;:800');
});

it('shows an empty state instead of an empty chart', function () {
    $html = Blade::render('<x-synapse-chart id="x" type="line" :series="[]" />');

    expect($html)->not->toContain('synapseChart(')->toContain('No data yet');
});

it('treats an all-zero series as empty', function () {
    expect(Blade::render('<x-synapse-chart id="x" type="donut" :series="[0, 0]" />'))->not->toContain('synapseChart(');
});
