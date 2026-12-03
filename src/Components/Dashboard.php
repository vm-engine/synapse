<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** A named dashboard of module widgets: <x-synapse-dashboard name="home" />. */
class Dashboard extends Component
{
    public function __construct(public string $name = 'home') {}

    public function render(): View
    {
        return view('synapse::components.dashboard');
    }
}
