<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);

it('registers synapseChart in the shipped components js and imports apexcharts lazily', function () use ($root) {
    $js = (string) file_get_contents($root.'/stubs/synapps/resources/js/synapse-components.js');

    expect($js)->toContain("Alpine.data('synapseChart'")
        ->toContain("import('apexcharts')")
        ->not->toContain("import ApexCharts from 'apexcharts'");
});

it('adds apexcharts to the core npm dependencies of setup and reconfig', function (string $file) use ($root) {
    expect((string) file_get_contents($root.'/src/Console/Commands/'.$file))->toContain("'apexcharts' => '^7.8'");
})->with(['SynAppsSetup.php', 'SynAppsReconfig.php']);
