<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Log;
use VmEngine\Synapse\Robots\RobotsRules;

/** What the rules say about a request: ['noindex' => bool, 'nofollow' => bool]. */
function robotsFor(RobotsRules $rules, string $uri, ?string $routeName = null): array
{
    $request = Request::create($uri, 'GET');

    if ($routeName !== null) {
        $route = (new Route('GET', $uri, fn () => 'ok'))->name($routeName);
        $request->setRouteResolver(fn () => $route);
    }

    return $rules->resolve($request);
}

it('resolves to nothing without rules', function () {
    expect(robotsFor(new RobotsRules, '/anything'))->toBe(['noindex' => false, 'nofollow' => false]);
});

it('matches by url, path, route and regex', function () {
    $rules = fakeRobotsRules([
        ['url' => '/search', 'noindex' => true],
        ['path' => '/tag/*', 'nofollow' => true],
        ['route' => 'cms.download.*', 'noindex' => true],
        ['regex' => '^/draft/\d+$', 'noindex' => true, 'nofollow' => true],
    ]);

    expect(robotsFor($rules, '/search?q=a'))->toBe(['noindex' => true, 'nofollow' => false])
        ->and(robotsFor($rules, '/tag/php'))->toBe(['noindex' => false, 'nofollow' => true])
        ->and(robotsFor($rules, '/files/1', 'cms.download.stream'))->toBe(['noindex' => true, 'nofollow' => false])
        ->and(robotsFor($rules, '/draft/7'))->toBe(['noindex' => true, 'nofollow' => true])
        ->and(robotsFor($rules, '/about'))->toBe(['noindex' => false, 'nofollow' => false]);
});

it('uses the decoded path, so an encoded url still matches', function () {
    $rules = fakeRobotsRules([['url' => '/café', 'noindex' => true]]);

    expect(robotsFor($rules, '/caf%C3%A9')['noindex'])->toBeTrue();
});

it('combines every matching rule, the most restrictive winning', function () {
    $rules = fakeRobotsRules([
        ['path' => '/shop/*', 'noindex' => true],
        ['url' => '/shop/cart', 'nofollow' => true],
    ]);

    expect(robotsFor($rules, '/shop/cart'))->toBe(['noindex' => true, 'nofollow' => true])
        ->and(robotsFor($rules, '/shop/item'))->toBe(['noindex' => true, 'nofollow' => false]);
});

it('loads the robots key of every module from the compiled config', function () {
    $rules = new RobotsRules;
    $rules->loadFromConfig([
        'shop' => ['robots' => [['url' => '/cart', 'noindex' => true]]],
        'blog' => ['robots' => [['path' => '/draft/*', 'nofollow' => true]]],
        'plain' => ['name' => 'No robots key'],
    ]);

    expect(robotsFor($rules, '/cart')['noindex'])->toBeTrue()
        ->and(robotsFor($rules, '/draft/1')['nofollow'])->toBeTrue()
        ->and($rules->problems())->toBe([]);
});

it('skips an invalid rule, keeps the valid ones and logs the problem once', function () {
    Log::spy();
    $rules = new RobotsRules;
    $rules->loadFromConfig(['shop' => ['robots' => [
        ['url' => 'no-slash', 'noindex' => true],
        'not an object',
        ['url' => '/ok', 'noindex' => true],
    ]]]);

    expect(robotsFor($rules, '/ok')['noindex'])->toBeTrue()
        ->and($rules->problems())->toHaveCount(2)
        ->and(implode(' ', $rules->problems()))->toContain('shop.robots[0]')->toContain('shop.robots[1]');

    Log::shouldHaveReceived('warning')->twice();
});

it('ignores a robots key that is not a list', function () {
    $rules = new RobotsRules;
    $rules->loadFromConfig(['shop' => ['robots' => 'nope']]);

    expect(robotsFor($rules, '/x'))->toBe(['noindex' => false, 'nofollow' => false])
        ->and($rules->problems())->toHaveCount(1);
});

it('fails closed when a regex cannot be evaluated and reports it once', function () {
    Log::spy();
    $rules = fakeRobotsRules([['regex' => '^/x', 'noindex' => true], ['regex' => '^/y', 'nofollow' => true]]);

    // An invalid UTF-8 path makes preg_match fail: a restriction that can't be checked still applies.
    expect(robotsFor($rules, '/%FF'))->toBe(['noindex' => true, 'nofollow' => true])
        ->and(robotsFor($rules, '/%FF'))->toBe(['noindex' => true, 'nofollow' => true]);

    Log::shouldHaveReceived('warning')->twice();
});

it('is a lazy singleton filled from the compiled modules config', function () {
    config(['synapps.modules.shop.robots' => [['url' => '/cart', 'noindex' => true]]]);
    app()->forgetInstance(RobotsRules::class);

    expect(robotsFor(app(RobotsRules::class), '/cart')['noindex'])->toBeTrue()
        ->and(app(RobotsRules::class))->toBe(app(RobotsRules::class));
});
