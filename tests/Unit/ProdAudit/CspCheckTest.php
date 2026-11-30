<?php

declare(strict_types=1);

use VmEngine\Synapse\ProdAudit\Checks\CspCheck;

it('passes a clean csp config', function () {
    config(['synapps.apps.csp' => ['script_src' => ['https://cdn.example.com']], 'livewire.csp_safe' => true]);

    $findings = (new CspCheck)->run();

    expect($findings)->toHaveCount(1)->and($findings[0]->severity->value)->toBe('pass');
});

it('fails wildcard origins and unsafe script keywords', function () {
    config(['synapps.apps.csp' => ['script_src' => ["'unsafe-eval'", "'unsafe-inline'", '*'], 'img_src' => ['https:']], 'livewire.csp_safe' => true]);

    $messages = array_map(fn ($f) => $f->message, (new CspCheck)->run());

    expect($messages)->toContain('CSP script_src allows any origin (*)')
        ->toContain('CSP img_src allows any origin (https:)')
        ->toContain("CSP script_src allows 'unsafe-eval'")
        ->toContain("CSP script_src allows 'unsafe-inline'");
});

it('warns when livewire csp_safe is off', function () {
    config(['synapps.apps.csp' => [], 'livewire.csp_safe' => false]);

    $findings = (new CspCheck)->run();

    expect($findings[0]->severity->value)->toBe('warn')->and($findings[0]->message)->toContain('csp_safe');
});
