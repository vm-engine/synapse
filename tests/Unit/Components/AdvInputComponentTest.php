<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;
use VmEngine\Synapse\Components\AdvInput;

describe('AdvInput class', function () {
    it('resolves presets to a character class', function (string $preset, string $regex) {
        expect((new AdvInput(allow: $preset))->allowRegex())->toBe($regex);
    })->with([
        ['digits', '[0-9]'],
        ['alpha', '[A-Za-z]'],
        ['alphanumeric', '[A-Za-z0-9]'],
        ['hex', '[0-9A-Fa-f]'],
    ]);

    it('turns a literal list into an escaped character class', function () {
        expect((new AdvInput(allow: '0-9]^\\'))->allowRegex())->toBe('[0\\-9\\]\\^\\\\]');
    });

    it('has no allow regex when allow is empty', function () {
        expect((new AdvInput)->allowRegex())->toBeNull()
            ->and((new AdvInput(allow: ''))->allowRegex())->toBeNull();
    });

    it('lets length win over maxlength', function () {
        expect((new AdvInput(maxlength: 10, length: 16))->limit)->toBe(16)
            ->and((new AdvInput(maxlength: 10))->limit)->toBe(10)
            ->and((new AdvInput)->limit)->toBeNull();
    });

    it('rejects an unknown case and an invalid pattern', function () {
        expect(fn () => new AdvInput(case: 'title'))->toThrow(InvalidArgumentException::class)
            ->and(fn () => new AdvInput(pattern: '[A-'))->toThrow(InvalidArgumentException::class);
    });

    it('builds the JS config', function () {
        $config = (new AdvInput(allow: 'digits', length: 16, case: 'upper', trim: true))->config('form.nik');

        expect($config)->toMatchArray([
            'allow' => '[0-9]', 'pattern' => null, 'case' => 'upper',
            'max' => 16, 'exact' => true, 'trim' => true, 'model' => 'form.nik',
        ])->and($config)->toHaveKey('left');
    });

    it('sets numeric inputmode for digits and describedby for a counter, never a native maxlength', function () {
        $attributes = (new AdvInput(allow: 'digits', maxlength: 8, counter: true))->inputAttributes();

        expect($attributes)->toMatchArray(['inputmode' => 'numeric'])
            ->not->toHaveKey('maxlength')
            ->and($attributes['aria-describedby'])->toStartWith('adv-input-counter-');
        expect((new AdvInput(allow: 'alpha'))->inputAttributes())->toBe([]);
    });
});

describe('AdvInput view', function () {
    beforeEach(function () {
        view()->addNamespace('synapse', __DIR__.'/../../../resources/views');
        Blade::component(AdvInput::class, 'synapse-adv-input');
        view()->share('errors', new ViewErrorBag);
    });

    /** @return array<string, mixed> */
    function advInputConfig(string $html): array
    {
        preg_match('/synapseAdvInput\((\{.*?\})\)"/s', html_entity_decode($html), $match);

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    it('renders a plain form-input that passes attributes through and keeps wire:model', function () {
        $html = Blade::render('<x-synapse-adv-input allow="digits" length="16" id="nik" wire:model="nik" />');

        expect($html)->toContain('form-input')
            ->toContain('id="nik"')
            ->toContain('wire:model="nik"')
            ->not->toContain('maxlength=')
            ->toContain('inputmode="numeric"')
            ->toContain('x-on:input="onInput"')
            ->not->toContain('x-model')
            ->not->toContain('adv-input-counter');
        expect(advInputConfig($html))->toMatchArray(['allow' => '[0-9]', 'max' => 16, 'exact' => true, 'model' => 'nik']);
    });

    it('shows a described counter only when asked', function () {
        $html = Blade::render('<x-synapse-adv-input counter maxlength="50" />');

        expect($html)->toContain('x-text="label"')
            ->toContain('x-bind:data-state="state"')
            ->toMatch('/aria-describedby="(adv-input-counter-\w+)".*id="\1"/s');
    });

    it('renders prefix and suffix slots as input-group items', function () {
        $html = Blade::render('<x-synapse-adv-input><x-slot:prefix>+62</x-slot:prefix><x-slot:suffix>kg</x-slot:suffix></x-synapse-adv-input>');

        expect($html)->toContain('input-group-item left')->toContain('+62')
            ->toContain('input-group-item right')->toContain('kg')
            ->toContain('x-ref="prefix"')->toContain('x-ref="suffix"');
    });
});
