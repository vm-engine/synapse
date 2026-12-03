<x-synapse-panel :title="$label">
    <div class="syn-panel-body px-5 py-4 sm:px-6">
        <x-synapse-chart
            :id="$id"
            :type="$type"
            :series="$series"
            :labels="$labels"
            :height="$height"
        />
    </div>
</x-synapse-panel>
