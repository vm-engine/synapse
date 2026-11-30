<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use VmEngine\Synapse\Http\Middlewares\RobotsHeader;
use VmEngine\Synapse\Robots\Robots;
use VmEngine\Synapse\Robots\RobotsRules;

/**
 * Run the middleware for a GET and return every X-Robots-Tag value joined with " | ", or null
 * when there is none. $respond builds the response (it may call robots() like page code does).
 * Robots headers are a production concern, so $environment defaults to production.
 */
function robotsHeaderFor(string $uri, ?string $routeName = null, ?Closure $respond = null, string $environment = 'production'): ?string
{
    // Switched here, not in beforeEach: a production environment makes the test migrations ask for confirmation.
    app()->detectEnvironment(fn () => $environment);

    $request = Request::create($uri, 'GET');

    if ($routeName !== null) {
        $route = (new Route('GET', $uri, fn () => 'ok'))->name($routeName);
        $request->setRouteResolver(fn () => $route);
    }

    $middleware = new RobotsHeader(app(RobotsRules::class), app(Robots::class));
    $response = $middleware->handle($request, fn () => $respond ? $respond() : new Response('ok'));

    return $response->headers->has('X-Robots-Tag') ? implode(' | ', $response->headers->all('x-robots-tag')) : null;
}

// Testbench rolls its migrations back when a test ends, and that asks for confirmation in production.
afterEach(function () {
    app()->detectEnvironment(fn () => 'testing');
});

it('does nothing outside production, whatever the rules and page code say', function (string $environment) {
    fakeRobotsRules([['path' => '/*', 'noindex' => true, 'nofollow' => true]]);

    expect(robotsHeaderFor('/page', respond: fn () => tap(new Response('ok'), fn () => robots()->noindex()->nofollow()), environment: $environment))->toBeNull();
})->with(['local', 'testing', 'staging']);

it('leaves an existing X-Robots-Tag alone outside production', function () {
    fakeRobotsRules([['path' => '/*', 'nofollow' => true]]);

    expect(robotsHeaderFor('/page', respond: fn () => new Response('ok', 200, ['X-Robots-Tag' => 'noarchive']), environment: 'staging'))->toBe('noarchive');
});

it('adds no header when nothing matches', function () {
    fakeRobotsRules([['url' => '/search', 'noindex' => true]]);

    expect(robotsHeaderFor('/about'))->toBeNull();
});

it('sends the directives of the matching rules', function () {
    fakeRobotsRules([
        ['url' => '/search', 'noindex' => true],
        ['path' => '/tag/*', 'noindex' => true, 'nofollow' => true],
        ['route' => 'files.*', 'nofollow' => true],
    ]);

    expect(robotsHeaderFor('/search'))->toBe('noindex')
        ->and(robotsHeaderFor('/tag/php'))->toBe('noindex, nofollow')
        ->and(robotsHeaderFor('/f/1', 'files.show'))->toBe('nofollow');
});

it('adds what page code sets while rendering', function () {
    fakeRobotsRules([]);

    expect(robotsHeaderFor('/page', respond: fn () => tap(new Response('ok'), fn () => robots()->noindex())))->toBe('noindex');
});

it('merges rules and runtime flags, the most restrictive winning', function () {
    fakeRobotsRules([['url' => '/page', 'noindex' => true]]);

    expect(robotsHeaderFor('/page', respond: fn () => tap(new Response('ok'), fn () => robots()->nofollow())))->toBe('noindex, nofollow');
});

it('works for any response type and status', function () {
    fakeRobotsRules([['path' => '/*', 'noindex' => true]]);

    expect(robotsHeaderFor('/file.pdf', respond: fn () => new Response('%PDF', 200, ['Content-Type' => 'application/pdf'])))->toBe('noindex')
        ->and(robotsHeaderFor('/old', respond: fn () => new RedirectResponse('/new')))->toBe('noindex')
        ->and(robotsHeaderFor('/missing', respond: fn () => new Response('nope', 404)))->toBe('noindex');
});

it('extends an existing unqualified header and keeps what is already there', function (string $existing, string $expected) {
    fakeRobotsRules([['url' => '/page', 'noindex' => true, 'nofollow' => true]]);

    expect(robotsHeaderFor('/page', respond: fn () => new Response('ok', 200, ['X-Robots-Tag' => $existing])))->toBe($expected);
})->with([
    'adds the missing one' => ['noindex', 'noindex, nofollow'],
    'adds both' => ['noarchive', 'noarchive, noindex, nofollow'],
    'leaves a complete header alone' => ['noindex, nofollow', 'noindex, nofollow'],
    'none already covers both' => ['none', 'none'],
    'a parameter directive is not a user agent' => ['unavailable_after: 25 Jun 2030 15:00:00 PST', 'unavailable_after: 25 Jun 2030 15:00:00 PST, noindex, nofollow'],
]);

it('leaves a user-agent-qualified header untouched and adds its own value', function () {
    fakeRobotsRules([['url' => '/page', 'noindex' => true]]);

    expect(robotsHeaderFor('/page', respond: fn () => new Response('ok', 200, ['X-Robots-Tag' => 'googlebot: nofollow'])))
        ->toBe('googlebot: nofollow | noindex');
});

it('leaves a value with a user-agent qualifier later on untouched, so our tokens do not end up under it', function () {
    fakeRobotsRules([['url' => '/page', 'noindex' => true, 'nofollow' => true]]);

    expect(robotsHeaderFor('/page', respond: fn () => new Response('ok', 200, ['X-Robots-Tag' => 'noarchive, googlebot: nofollow'])))
        ->toBe('noarchive, googlebot: nofollow | noindex, nofollow');
});

it('does not mistake a date inside unavailable_after for a qualifier', function () {
    fakeRobotsRules([['url' => '/page', 'noindex' => true]]);

    expect(robotsHeaderFor('/page', respond: fn () => new Response('ok', 200, ['X-Robots-Tag' => 'unavailable_after: Wed, 25 Jun 2030 15:00:00 PST'])))
        ->toBe('unavailable_after: Wed, 25 Jun 2030 15:00:00 PST, noindex');
});

it('extends the unqualified value when a qualified one comes first', function () {
    fakeRobotsRules([['url' => '/page', 'nofollow' => true]]);

    $response = fn () => tap(new Response('ok'), function (Response $response): void {
        $response->headers->set('X-Robots-Tag', ['googlebot: noindex', 'noarchive']);
    });

    expect(robotsHeaderFor('/page', respond: $response))->toBe('googlebot: noindex | noarchive, nofollow');
});

it('is registered as global middleware, so a real request gets the header', function () {
    config(['synapps.modules.shop.robots' => [['path' => '/robots-probe*', 'noindex' => true]]]);
    app()->forgetInstance(RobotsRules::class);
    Illuminate\Support\Facades\Route::get('/robots-probe', fn () => 'ok');
    app()->detectEnvironment(fn () => 'production');

    expect(app(Kernel::class)->hasMiddleware(RobotsHeader::class))->toBeTrue();

    $this->get('/robots-probe')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/elsewhere')->assertHeaderMissing('X-Robots-Tag');
});
