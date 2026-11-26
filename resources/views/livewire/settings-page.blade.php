<div>
    <div class="space-y-5 sm:space-y-6">
        @foreach ($this->panels() as $panel)
            <x-synapse-panel :title="$panel->label()">
                <form
                    class="syn-panel-body space-y-5 px-5 py-4 sm:px-6"
                    wire:submit="save('{{ $this->panelId($panel) }}')"
                >
                    @foreach ($this->sections($panel) as $section)
                        @if ($section['features'])
                            <x-synapse-section-heading :title="__('Features')" />
                        @endif

                        @foreach ($section['inputs'] as $input)
                            <div wire:key="{{ $input['key'] }}">
                                @include('synapse::livewire.partials.field-input', $input)

                                @if ($this->inTenant())
                                    @if ($this->overridden($input['setting']))
                                        <button
                                            class="btn secondary mt-2"
                                            type="button"
                                            wire:click="resetToGlobal('{{ $input['setting'] }}')"
                                        >{{ __('Reset to global') }}</button>
                                    @else
                                        <p class="form-help mt-1">{{ __('Using the global value.') }}</p>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    @endforeach

                    @if ($this->canUpdate())
                        <div class="flex items-center gap-3">
                            <x-synapse-save-button
                                action="save"
                                submit
                            />
                        </div>
                    @endif
                </form>
            </x-synapse-panel>
        @endforeach
    </div>
</div>
