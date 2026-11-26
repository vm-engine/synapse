<?php

declare(strict_types=1);

use Livewire\Livewire;
use Tests\Support\Resources\ProductResource;
use Tests\Support\Resources\UsesResourceFixtures;
use VmEngine\Synapse\Livewire\ResourceForm;
use VmEngine\Synapse\Resources\Field;
use VmEngine\Synapse\Resources\ResourceRegistry;

uses(UsesResourceFixtures::class);

beforeEach(function () {
    $this->setUpResourceFixtures();
    registerSynapseComponents();
    authorizeResources();
});

it('shows a field description as the hint under its input, linked for screen readers', function () {
    app(ResourceRegistry::class)->registerInstance(new class extends ProductResource
    {
        public function fields(): array
        {
            return [
                Field::text('name')->description('Shown on invoices'),
                Field::toggle('active')->description('Hidden products are not listed'),
                Field::number('price'),
            ];
        }
    });

    Livewire::test(ResourceForm::class, ['resource' => 'product'])
        ->assertSee('Shown on invoices')
        ->assertSee('Hidden products are not listed')
        ->assertSeeHtml('id="f-data-name-hint"')
        ->assertSeeHtml('aria-describedby="f-data-active-hint"')
        ->assertDontSeeHtml('id="f-data-price-hint"');
});
