{{-- One input for a declared Field, shared by ResourceForm and SettingsPage. Receives $field, $key
     (the wire:model path) and $id (the id x-synapse-field derives from $key); the component supplies
     optionsFor($field). A field's description() becomes the muted hint under the input. --}}
@if ($field->inputView)
    @include($field->inputView, [
        'field' => $field,
        'key' => $key,
    ])
@elseif ($field->type === 'text')
    <x-synapse-field
        :name="$key"
        :label="$field->label"
        :required="$field->required"
        :hint="$field->description"
    />
@elseif ($field->type === 'textarea')
    <x-synapse-field
        :name="$key"
        :label="$field->label"
        :required="$field->required"
        :hint="$field->description"
        type="textarea"
    />
@elseif ($field->type === 'number')
    <x-synapse-field
        :name="$key"
        :label="$field->label"
        :required="$field->required"
        :hint="$field->description"
        type="number"
        step="any"
        inputmode="decimal"
    />
@elseif ($field->type === 'date')
    <x-synapse-field
        :name="$key"
        :label="$field->label"
        :required="$field->required"
        :hint="$field->description"
    >
        <x-synapse-datepicker
            :id="$id"
            wire:model.live="{{ $key }}"
        />
    </x-synapse-field>
@elseif ($field->type === 'toggle')
    <div>
        <x-synapse-toggler
            :id="$id"
            :label="$field->label"
            :aria-describedby="$field->description === null ? null : $id . '-hint'"
            wire:model="{{ $key }}"
        />
        @if ($field->description !== null)
            <p
                class="form-help"
                id="{{ $id }}-hint"
            >{{ $field->description }}</p>
        @endif
    </div>
@else
    <x-synapse-field
        :name="$key"
        :label="$field->label"
        :required="$field->required"
        :hint="$field->description"
    >
        <x-synapse-adv-select
            :wire-model="$key"
            :options="$this->optionsFor($field)"
            :multiple="$field->type === 'tags'"
        />
    </x-synapse-field>
@endif
