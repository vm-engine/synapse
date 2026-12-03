<div
    class="p-5"
    x-data="{ pageName: 'Dashboard', isHome: false }"
>
    <x-synapse-breadcrumbs :breadcrumbs="$breadcrumbs ?? null" />
    <x-synapse-dashboard name="home" />
</div>
