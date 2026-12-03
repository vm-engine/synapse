<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Dashboard;

/** Renders a Livewire component of the module's own inside a panel. The component handles its own errors. */
abstract class CustomWidget extends Widget
{
    /** The Livewire component name, e.g. "example::pages.dashboard-panel". */
    abstract public function component(): string;

    /** @return array<string, mixed> mount parameters for the component */
    public function props(): array
    {
        return [];
    }

    final public function view(): string
    {
        return 'synapse::dashboard.custom';
    }

    final public function data(): array
    {
        return ['label' => $this->shownLabel(), 'livewire' => $this->component(), 'props' => $this->props()];
    }
}
