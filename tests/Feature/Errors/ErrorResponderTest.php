<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use VmEngine\Synapse\Exceptions\UserFacing;

/** Set the environment name and debug flag the responder reads. */
function errorEnv(string $env, bool $debug): void
{
    app()->detectEnvironment(fn (): string => $env);
    config(['app.debug' => $debug]);
}

beforeEach(function () {
    $this->withoutMiddleware(ValidateCsrfToken::class);

    Route::middleware('web')->group(function () {
        Route::get('/boom', fn () => throw new RuntimeException('secret sql'));
        Route::get('/denied', fn () => abort(403, 'No access'));
        Route::get('/missing', fn () => abort(404));
        Route::get('/teapot', fn () => abort(429));
        Route::get('/invalid', fn () => throw ValidationException::withMessages(['a' => 'bad']));
        Route::get('/friendly', fn () => throw new class('Order already shipped') extends RuntimeException implements UserFacing {});
    });

    $this->generic5xx = __('Something went wrong on our side. Please try again later.');
    $this->generic4xx = __('We could not process your request.');
    $this->livewire = ['X-Livewire' => '1'];
});

afterEach(function () {
    // Testbench rolls migrations back on teardown, which prompts for confirmation in production.
    errorEnv('testing', true);
});

it('defers to the normal stack page in local with debug on', function () {
    errorEnv('local', true);

    $this->get('/boom')->assertStatus(500)->assertDontSee($this->generic5xx);
    $this->get('/boom', $this->livewire)->assertStatus(500)->assertHeaderMissing('X-Synapse-Error');
});

it('shows the real message in local with debug off', function () {
    errorEnv('local', false);

    $this->get('/boom')->assertStatus(500)->assertSee('secret sql')->assertSessionHas('danger', 'secret sql');

    $this->get('/boom', $this->livewire)
        ->assertStatus(500)
        ->assertHeader('X-Synapse-Error', '1')
        ->assertJson(['message' => 'secret sql', 'title' => __('Error')])
        ->assertSessionHas('danger', 'secret sql');
});

it('redacts to the generic message in production with debug on, except user-facing errors', function () {
    errorEnv('production', true);

    $this->get('/boom')->assertStatus(500)->assertSee($this->generic5xx)->assertDontSee('secret sql');
    $this->get('/friendly')->assertStatus(500)->assertSee('Order already shipped');
    $this->get('/boom', $this->livewire)->assertJson(['message' => $this->generic5xx]);
});

it('always shows the generic message in production with debug off', function () {
    errorEnv('production', false);

    $this->get('/boom')->assertStatus(500)->assertSee($this->generic5xx)->assertDontSee('secret sql');
    $this->get('/friendly')->assertSee($this->generic5xx)->assertDontSee('Order already shipped');
    $this->get('/teapot')->assertStatus(429)->assertSee($this->generic4xx)->assertDontSee($this->generic5xx);
});

it('leaves a 404 to the application page in every environment and request type', function (string $env, bool $debug) {
    errorEnv($env, $debug);

    $this->get('/missing')->assertNotFound()->assertSessionMissing('danger');
    $this->get('/missing', $this->livewire)->assertNotFound()->assertHeaderMissing('X-Synapse-Error');
})->with([['local', true], ['local', false], ['production', true], ['production', false]]);

it('redirects a full-page 403 back with the message flashed', function () {
    errorEnv('production', false);

    $this->get('/denied', ['referer' => url('/somewhere')])
        ->assertRedirect(url('/somewhere'))
        ->assertSessionHas('danger', $this->generic4xx);
});

it('falls back when a 403 has no usable previous page', function () {
    errorEnv('production', false);

    $this->get('/denied')->assertRedirect(url('/'));
    $this->get('/denied', ['referer' => url('/denied')])->assertRedirect(url('/'));
});

it('answers a Livewire 403 with a toastr body instead of a redirect', function () {
    errorEnv('production', true);

    $this->get('/denied', $this->livewire)
        ->assertForbidden()
        ->assertHeader('X-Synapse-Error', '1')
        ->assertJson(['message' => 'No access']);
});

it('does not touch JSON requests, validation or unauthenticated errors', function () {
    errorEnv('production', false);

    $this->getJson('/boom')->assertStatus(500)->assertHeaderMissing('X-Synapse-Error');
    $this->get('/invalid')->assertRedirect()->assertSessionHasErrors('a');
});
