<div class="flex grow flex-col">
    @if ($state === 'ok')
        @include($kindView, $data)
    @elseif ($state === 'error')
        <x-synapse-panel :title="$label">
            <div class="syn-panel-body px-5 py-4 text-sm text-red-600 sm:px-6 dark:text-red-400">
                {{ __('This widget could not be loaded.') }}
            </div>
        </x-synapse-panel>
    @endif
</div>
