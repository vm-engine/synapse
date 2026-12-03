{{--
    Dashboard Component — the widgets modules declare in module.json "widgets" for this dashboard name,
    with per-user show/hide and reorder. Needs no auth package: signed-out visitors get the defaults.

    Usage: <x-synapse-dashboard name="home" />
--}}
<livewire:synapse-dashboard-board :name="$name" />
