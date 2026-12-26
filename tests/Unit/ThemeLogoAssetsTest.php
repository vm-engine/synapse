<?php

declare(strict_types=1);

it('ships every image the theme layouts reference', function (string $theme): void {
    $stubs = dirname(__DIR__, 2).'/stubs';
    $referenced = 0;

    foreach (glob("$stubs/themes/$theme/layouts/{*,*/*}.blade.php", GLOB_BRACE) as $layout) {
        preg_match_all("/(theme_asset|asset)\('(?:assets\/)?(images\/[^']+)'\)/", file_get_contents($layout), $matches, PREG_SET_ORDER);

        foreach ($matches as [, $helper, $path]) {
            $root = $helper === 'theme_asset' ? "$stubs/themes/$theme/assets" : "$stubs/synapps/resources/assets";

            expect("$root/$path")->toBeFile();
            $referenced++;
        }
    }

    expect($referenced)->toBeGreaterThan(0);
})->with(['default', 'application']);
