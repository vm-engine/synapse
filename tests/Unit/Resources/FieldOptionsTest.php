<?php

declare(strict_types=1);

use Tests\Support\Resources\ProductResource;
use VmEngine\Synapse\Resources\Field;
use VmEngine\Synapse\Resources\ResourceRegistry;

it('resolves closure options only when asked, once per request', function () {
    $calls = 0;
    $field = Field::select('warehouse', function () use (&$calls): array {
        $calls++;

        return [1 => 'Main'];
    });

    expect($calls)->toBe(0)
        ->and($field->options())->toBe([1 => 'Main'])
        ->and($field->options())->toBe([1 => 'Main'])
        ->and($calls)->toBe(1)
        ->and($field->lacksOptions())->toBeFalse();
});

it('keeps array options as they were', function () {
    expect(Field::select('status', ['live' => 'Live'])->options())->toBe(['live' => 'Live'])
        ->and(Field::select('status', [])->lacksOptions())->toBeTrue()
        ->and(Field::text('name')->lacksOptions())->toBeFalse();
});

it('registers a resource with closure options without running them', function () {
    app(ResourceRegistry::class)->registerInstance(new class extends ProductResource
    {
        public function fields(): array
        {
            return [Field::select('status', fn (): array => throw new RuntimeException('options ran'))];
        }
    });

    expect(app(ResourceRegistry::class)->has('product'))->toBeTrue();
});

it('carries a description', function () {
    expect(Field::text('name')->description('Shown on invoices')->description)->toBe('Shown on invoices')
        ->and(Field::text('name')->description)->toBeNull();
});
