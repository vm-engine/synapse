<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Registered on the exception handler by SynapseServiceProvider. Returns null to leave rendering to
 * Laravel (local + debug, 404, JSON/API, validation, authentication).
 *
 * Otherwise: a Livewire request gets a JSON body the JS hook turns into a toastr, a full-page 403
 * redirects back, and any other full-page error renders the error view with the message in it. The
 * message is always flashed to the `danger` session key.
 */
final class ErrorResponder
{
    public function render(Throwable $e, Request $request): ?Response
    {
        $status = $this->status($e);

        if ($this->deferred($e, $request, $status)) {
            return null;
        }

        $message = $this->message($e, $status);

        if ($request->hasSession()) {
            $request->session()->flash('danger', $message);
        }

        if ($request->hasHeader('X-Livewire')) {
            return response()->json(['title' => __('Error'), 'message' => $message], $status, ['X-Synapse-Error' => '1']);
        }

        if ($status === 403) {
            return redirect()->to($this->back($request));
        }

        return response()->view(
            view()->exists("errors.{$status}") ? "errors.{$status}" : 'synapse::errors.generic',
            [
                'exception' => $e instanceof HttpExceptionInterface ? $e : new HttpException($status),
                'synapseMessage' => $message,
                'status' => $status,
            ],
            $status,
        );
    }

    private function status(Throwable $e): int
    {
        return match (true) {
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            $e instanceof AuthorizationException => 403,
            $e instanceof TokenMismatchException => 419,
            $e instanceof ModelNotFoundException => 404,
            default => 500,
        };
    }

    private function deferred(Throwable $e, Request $request, int $status): bool
    {
        if ($e instanceof ValidationException || $e instanceof AuthenticationException || $e instanceof HttpResponseException || $status === 404) {
            return true;
        }

        if (app()->isLocal() && config('app.debug')) {
            return true;
        }

        return ! $request->hasHeader('X-Livewire') && ($request->expectsJson() || $request->is('api/*'));
    }

    private function message(Throwable $e, int $status): string
    {
        $generic = $status < 500
            ? __('We could not process your request.')
            : __('Something went wrong on our side. Please try again later.');

        $real = $e->getMessage();

        $show = app()->isLocal() || (config('app.debug') && $this->safe($e));

        return $show && $real !== '' ? $real : $generic;
    }

    private function safe(Throwable $e): bool
    {
        return $e instanceof UserFacing || $e instanceof AuthorizationException || $e instanceof HttpExceptionInterface;
    }

    /** The previous page; the backend dashboard (or `/`) when there is none or it is the page that just failed. */
    private function back(Request $request): string
    {
        // Not url()->previous(): without a referer it answers `/`, which would hide the fallback below.
        $previous = $request->headers->get('referer') ?: ($request->hasSession() ? $request->session()->previousUrl() : null);

        if ($previous && $previous !== $request->fullUrl()) {
            return $previous;
        }

        if (function_exists('backend_route') && Route::has(backend_route('home.dashboard', nameOnly: true))) {
            return backend_route('home.dashboard');
        }

        return url('/');
    }
}
