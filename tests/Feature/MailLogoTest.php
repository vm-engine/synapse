<?php

declare(strict_types=1);

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\File;

function renderedMail(): string
{
    return (string) (new MailMessage)->line('Hello')->render();
}

beforeEach(function (): void {
    $this->publicPath = sys_get_temp_dir().'/synapse-mail-'.uniqid();
    $this->app->usePublicPath($this->publicPath);
    config(['app.name' => 'Acme']);
});

afterEach(fn () => File::deleteDirectory($this->publicPath));

it('puts the published logo in the mail header', function (): void {
    File::ensureDirectoryExists($this->publicPath.'/assets/images/logo');
    File::copy(
        dirname(__DIR__, 2).'/stubs/synapps/resources/assets/images/logo/wordmark.png',
        $this->publicPath.'/assets/images/logo/wordmark.png',
    );

    expect(renderedMail())->toContain('assets/images/logo/wordmark.png')->toContain('alt="Acme"');
});

it('falls back to the app name when the logo is not published', function (): void {
    expect(renderedMail())->not->toContain('wordmark.png')->toContain('Acme');
});

it('escapes the app name once in the logo alt text', function (): void {
    File::ensureDirectoryExists($this->publicPath.'/assets/images/logo');
    File::put($this->publicPath.'/assets/images/logo/wordmark.png', 'png');
    config(['app.name' => 'A & B']);

    expect(renderedMail())->toContain('alt="A &amp; B"');
});
