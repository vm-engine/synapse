<?php

declare(strict_types=1);

it("lists and edits central dbconf() rows only, never another tenant's", function () {
    $stub = (string) file_get_contents(__DIR__.'/../../../stubs/modules/settings/resources/views/components/configuration-list/configuration-list.php');

    expect($stub)->toContain("Config::query()->where('tenant_id', 0)->findOrFail(\$id)")
        ->toContain("\$query = Config::query()->where('tenant_id', 0);")
        ->not->toContain('Config::findOrFail(');
});
