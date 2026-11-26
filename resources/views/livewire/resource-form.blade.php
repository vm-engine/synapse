<div>
    <div class="space-y-5 sm:space-y-6">
        <x-synapse-panel :title="$this->title()">
            <form
                class="syn-panel-body space-y-5 px-5 py-4 sm:px-6"
                wire:submit="save"
            >
                @foreach ($this->inputs() as $input)
                    @include('synapse::livewire.partials.field-input', $input)
                @endforeach

                @if ($this->usesActionBar())
                    <x-synapse-form-action-bar
                        action="save"
                        :cancel-url="$this->indexUrl()"
                    />
                @else
                    <div class="flex items-center gap-3">
                        <x-synapse-save-button
                            action="save"
                            submit
                        />
                        @if ($this->indexUrl())
                            <a
                                class="btn"
                                href="{{ $this->indexUrl() }}"
                                wire:navigate
                            >{{ __('Cancel') }}</a>
                        @endif
                    </div>
                @endif
            </form>
        </x-synapse-panel>
    </div>
</div>
