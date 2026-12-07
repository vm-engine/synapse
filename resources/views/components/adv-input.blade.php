{{--
    Adv Input Component

    Text input that restricts WHICH characters can be typed or pasted. Not a mask: wire:model receives
    the text exactly as typed (leading zeros kept).

    Props:
    - allow (string): preset "digits" | "alpha" | "alphanumeric" | "hex", or a literal list of allowed
      characters ("0123456789-/")
    - pattern (string): regex source tested per character, e.g. "[A-Z0-9]". A character must pass allow AND pattern
    - maxlength (int): maximum characters (typing and paste)
    - length (int): exact characters required (wins over maxlength); the counter adds "N left" and turns green when reached
    - counter (bool): show the character counter below the input
    - case (string): "upper" | "lower", applied as the user types (before the allow/pattern filter)
    - trim (bool): trim surrounding whitespace on blur

    Slots: prefix, suffix. Other attributes (id, wire:model, placeholder, aria-*, class, …) go to the input.
--}}
<div x-data="synapseAdvInput({{ json_encode($config($attributes->wire('model')->value())) }})">
    <div class="input-group">
        @isset($prefix)
            <span
                x-ref="prefix"
                class="input-group-item left"
            >{{ $prefix }}</span>
        @endisset
        <input
            type="text"
            x-ref="input"
            x-on:input="onInput"
            x-on:blur="onBlur"
            {{ $attributes->class(['form-input'])->merge($inputAttributes()) }}
        >
        @isset($suffix)
            <span
                x-ref="suffix"
                class="input-group-item right"
            >{{ $suffix }}</span>
        @endisset
    </div>
    @if ($counter)
        <p
            id="{{ $counterId }}"
            x-text="label"
            x-bind:data-state="state"
            class="mt-1 text-right text-xs text-gray-500 data-[state=done]:text-green-600 data-[state=full]:text-red-600 data-[state=warn]:text-amber-600"
        ></p>
    @endif
</div>
