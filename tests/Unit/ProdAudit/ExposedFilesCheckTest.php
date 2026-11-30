<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use VmEngine\Synapse\ProdAudit\Checks\ExposedFilesCheck;

beforeEach(fn () => $this->sandbox = prodAuditSandbox());
afterEach(fn () => File::deleteDirectory($this->sandbox));

it('passes a clean project', function () {
    $findings = (new ExposedFilesCheck)->run();

    expect($findings)->toHaveCount(1)->and($findings[0]->severity->value)->toBe('pass');
});

it('fails on secrets inside the web root and has no fix', function () {
    file_put_contents("{$this->sandbox}/public/.env", 'X=1');
    mkdir("{$this->sandbox}/public/.git");

    $findings = (new ExposedFilesCheck)->run();

    expect(array_map(fn ($f) => $f->message, $findings))
        ->toBe(['public/.env is inside the web root', 'public/.git is inside the web root'])
        ->and($findings[0]->severity->value)->toBe('fail')
        ->and($findings[0]->fix)->toBeNull();
});

it('warns about the dummy module', function () {
    mkdir("{$this->sandbox}/synapps/modules/dummy");

    $findings = (new ExposedFilesCheck)->run();

    expect($findings[0]->severity->value)->toBe('warn')->and($findings[0]->message)->toContain('dummy');
});

it('accepts published assets in public/vendor but flags a real vendor directory', function () {
    mkdir("{$this->sandbox}/public/vendor/livewire", 0777, true);
    file_put_contents("{$this->sandbox}/public/vendor/livewire/livewire.js", '//');

    expect((new ExposedFilesCheck)->run()[0]->severity->value)->toBe('pass');

    file_put_contents("{$this->sandbox}/public/vendor/autoload.php", '<?php');

    expect((new ExposedFilesCheck)->run()[0]->message)->toBe('public/vendor/autoload.php is inside the web root');
});
