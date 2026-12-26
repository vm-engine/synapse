{{-- Rows are keyed by mode: Livewire registers wire:sort lists (and wire:sort:item tiles) only when an element is created, so entering customize mode must create new row elements instead of morphing attributes onto the old ones. --}}
<div class="space-y-5">
    @if ($this->canCustomize())
        <div class="flex justify-end gap-2">
            @if ($customizing)
                <button
                    class="btn secondary sm text-sm!"
                    type="button"
                    wire:click="resetLayout"
                >{{ __('Reset layout') }}</button>
                <button
                    class="btn primary sm text-sm!"
                    type="button"
                    wire:click="toggleCustomize"
                >{{ __('Done') }}</button>
            @else
                <button
                    class="btn secondary sm text-sm!"
                    type="button"
                    wire:click="toggleCustomize"
                >
                    <i
                        class="ph ph-sliders-horizontal"
                        aria-hidden="true"
                    ></i>
                    {{ __('Customize') }}
                </button>
            @endif
        </div>
    @endif

    @foreach ($this->layout['rows'] as $rowIndex => $row)
        @if ($customizing)
            <div
                class="flex min-h-10 items-center justify-center rounded-xl border-2 border-dashed border-gray-200 text-sm text-gray-400 dark:border-gray-700"
                wire:key="strip-{{ $rowIndex }}-{{ implode('-', array_column($row, 'id')) }}"
                wire:sort="moveWidget"
                wire:sort:group="dashboard"
                wire:sort:group-id="new-{{ $rowIndex }}"
            ><span wire:sort:ignore>{{ __('New row') }}</span></div>
        @endif

        <div
            class="flex flex-col gap-5 md:flex-row"
            wire:key="row-{{ implode('-', array_column($row, 'id')) }}-{{ $customizing ? 'edit' : 'view' }}"
            @if ($customizing)
                wire:sort="moveWidget"
                wire:sort:group="dashboard"
                wire:sort:group-id="row-{{ $rowIndex }}"
            @endif
        >
            @foreach ($row as $tile)
                <div
                    @class([
                        'flex min-w-0 flex-col',
                        'md:flex-1' => $tile['size'] === 'sm',
                        'md:flex-[2]' => $tile['size'] === 'md',
                        'md:flex-[3]' => $tile['size'] === 'lg',
                        'md:flex-[4]' => $tile['size'] === 'full',
                        'rounded-2xl ring-2 ring-brand-200 dark:ring-brand-800' => $customizing,
                    ])
                    wire:key="widget-{{ $tile['id'] }}"
                    @if ($customizing) wire:sort:item="{{ $tile['id'] }}" @endif
                >
                    @if ($customizing)
                        <div class="flex items-center justify-between gap-2 px-3 py-1.5">
                            <span
                                class="ph ph-dots-six-vertical cursor-grab text-lg text-gray-400"
                                title="{{ __('Drag to reorder') }}"
                                wire:sort:handle
                            ></span>
                            <span class="grow truncate text-sm text-gray-500">{{ $tile['label'] }}</span>
                            <button
                                class="btn-icon"
                                type="button"
                                aria-label="{{ __('Hide') }}"
                                wire:click="hide('{{ $tile['id'] }}')"
                                wire:sort:ignore
                            ><i class="ph ph-eye-slash" aria-hidden="true"></i></button>
                        </div>
                    @endif
                    <livewire:synapse-dashboard-widget
                        :dashboard="$name"
                        :widget-id="$tile['id']"
                        lazy.bundle
                        :key="'host-'.$tile['id']"
                    />
                </div>
            @endforeach
        </div>
    @endforeach

    @if ($customizing)
        <div
            class="flex min-h-10 items-center justify-center rounded-xl border-2 border-dashed border-gray-200 text-sm text-gray-400 dark:border-gray-700"
            wire:sort="moveWidget"
            wire:sort:group="dashboard"
            wire:sort:group-id="new-{{ count($this->layout['rows']) }}"
        ><span wire:sort:ignore>{{ __('New row') }}</span></div>

        <div class="space-y-2">
            <h4 class="text-sm font-medium text-gray-500">{{ __('Hidden widgets') }}</h4>
            <div
                class="flex min-h-12 flex-wrap items-center gap-2 rounded-xl border-2 border-dashed border-gray-200 p-2 dark:border-gray-700"
                wire:sort="moveWidget"
                wire:sort:group="dashboard"
                wire:sort:group-id="hidden"
            >
                @foreach ($this->layout['hidden'] as $tile)
                    <div
                        class="flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-sm dark:border-gray-800 dark:bg-white/[0.03]"
                        wire:key="hidden-{{ $tile['id'] }}"
                        wire:sort:item="{{ $tile['id'] }}"
                    >
                        <span
                            class="ph ph-dots-six-vertical cursor-grab text-gray-400"
                            title="{{ __('Drag to reorder') }}"
                            wire:sort:handle
                        ></span>
                        <span>{{ $tile['label'] }}</span>
                        <button
                            class="btn-icon"
                            type="button"
                            aria-label="{{ __('Show') }}"
                            wire:click="show('{{ $tile['id'] }}')"
                            wire:sort:ignore
                        ><i class="ph ph-eye" aria-hidden="true"></i></button>
                    </div>
                @endforeach
                @if ($this->layout['hidden'] === [])
                    <span
                        class="text-sm text-gray-400"
                        wire:sort:ignore
                    >{{ __('Drag a widget here to hide it.') }}</span>
                @endif
            </div>
        </div>
    @endif

    @if ($this->layout['rows'] === [] && $this->layout['hidden'] === [])
        <x-synapse-empty-state
            icon="ph ph-squares-four"
            :title="__('No widgets available.')"
        />
    @endif
</div>
