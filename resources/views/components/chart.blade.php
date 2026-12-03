{{--
    Chart Component — an apexcharts chart, imported lazily (Alpine: synapseChart).

    Props: id, type (donut|pie|line|bar), series, labels, height (120-800).
    Needs the apexcharts npm package (php artisan synapps:patch --force warns when it is missing).

    Usage: <x-synapse-chart id="status" type="donut" :series="[3, 5]" :labels="['Open', 'Closed']" />
--}}
@if ($hasData())
    <div
        data-chart="{{ $id }}"
        x-data="synapseChart({{ json_encode($config()) }})"
    >
        <div
            x-ref="host"
            style="min-height: {{ $height }}px"
            wire:ignore
            x-show="!failed"
        ></div>
        <p
            class="text-sm text-gray-500"
            x-show="failed"
            x-cloak
        >
            {{ __('The chart could not be loaded.') }}
        </p>
    </div>
@else
    <x-synapse-empty-state
        icon="ph ph-chart-bar"
        :title="__('No data yet')"
    />
@endif
