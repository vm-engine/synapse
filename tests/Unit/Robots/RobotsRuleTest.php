<?php

declare(strict_types=1);

use VmEngine\Synapse\Robots\RobotsRule;

it('accepts a rule with one matcher and a directive', function (array $raw) {
    expect(RobotsRule::problems($raw))->toBe([]);
})->with([
    'url' => [['url' => '/search', 'noindex' => true]],
    'path' => [['path' => '/tag/*', 'nofollow' => true]],
    'route' => [['route' => 'cms.download.*', 'noindex' => true, 'nofollow' => true]],
    'regex' => [['regex' => '^/tag/\d+$', 'noindex' => true]],
]);

it('reports what is wrong with a rule', function (array $raw, string $problem) {
    expect(implode(' | ', RobotsRule::problems($raw)))->toContain($problem);
})->with([
    'no matcher' => [['noindex' => true], 'needs one of url, path, route or regex'],
    'two matchers' => [['url' => '/a', 'path' => '/b/*', 'noindex' => true], 'use only one of'],
    'no directive' => [['url' => '/a'], 'neither noindex nor nofollow'],
    'directive false' => [['url' => '/a', 'noindex' => false], 'neither noindex nor nofollow'],
    'directive not boolean' => [['url' => '/a', 'noindex' => 'yes'], '"noindex" must be true or false'],
    'unknown key' => [['url' => '/a', 'noindex' => true, 'index' => false], 'unknown key "index"'],
    'url without slash' => [['url' => 'search', 'noindex' => true], '"url" must start with "/"'],
    'path without slash' => [['path' => 'tag/*', 'noindex' => true], '"path" must start with "/"'],
    'empty route' => [['route' => '', 'noindex' => true], '"route" must be a non-empty string'],
    'matcher not a string' => [['url' => 12, 'noindex' => true], '"url" must be a non-empty string'],
    'invalid regex' => [['regex' => '([a-z', 'noindex' => true], '"regex" is not a valid pattern'],
    'regex too long' => [['regex' => str_repeat('a', 201), 'noindex' => true], '"regex" is longer than 200 characters'],
]);

it('matches a url exactly, ignoring trailing slashes', function () {
    $rule = RobotsRule::from(['url' => '/search', 'noindex' => true]);

    expect($rule->matches('/search', null))->toBeTrue()
        ->and($rule->matches('/search/', null))->toBeTrue()
        ->and($rule->matches('/search/x', null))->toBeFalse()
        ->and($rule->matches('/', null))->toBeFalse();
});

it('matches the root only for url "/"', function () {
    $rule = RobotsRule::from(['url' => '/', 'noindex' => true]);

    expect($rule->matches('/', null))->toBeTrue()
        ->and($rule->matches('/search', null))->toBeFalse();
});

it('matches a path wildcard', function () {
    $rule = RobotsRule::from(['path' => '/tag/*', 'noindex' => true]);
    $locale = RobotsRule::from(['path' => '/*/tag/*', 'noindex' => true]);

    expect($rule->matches('/tag/php', null))->toBeTrue()
        ->and($rule->matches('/tag/php/page/2', null))->toBeTrue()
        ->and($rule->matches('/tag', null))->toBeFalse()
        ->and($rule->matches('/tags/php', null))->toBeFalse()
        ->and($rule->matches('/id/tag/php', null))->toBeFalse()
        ->and($locale->matches('/id/tag/php', null))->toBeTrue();
});

it('matches a route name or a wildcard on route names, and never an unnamed route', function () {
    $exact = RobotsRule::from(['route' => 'cms.download.stream', 'noindex' => true]);
    $wild = RobotsRule::from(['route' => 'cms.download.*', 'noindex' => true]);

    expect($exact->matches('/x', 'cms.download.stream'))->toBeTrue()
        ->and($exact->matches('/x', 'cms.download.other'))->toBeFalse()
        ->and($wild->matches('/x', 'cms.download.other'))->toBeTrue()
        ->and($wild->matches('/x', 'cms.page.show'))->toBeFalse()
        ->and($wild->matches('/x', null))->toBeFalse();
});

it('matches a regex exactly as written, with no implicit anchors', function () {
    $anchored = RobotsRule::from(['regex' => '^/tag/\d+$', 'noindex' => true]);
    $loose = RobotsRule::from(['regex' => 'draft', 'noindex' => true]);

    expect($anchored->matches('/tag/12', null))->toBeTrue()
        ->and($anchored->matches('/tag/12/x', null))->toBeFalse()
        ->and($anchored->matches('/tag/abc', null))->toBeFalse()
        ->and($loose->matches('/blog/draft/x', null))->toBeTrue()
        ->and($loose->matches('/blog/final', null))->toBeFalse();
});

it('lets a regex contain slashes, hashes and unicode without escaping', function () {
    expect(RobotsRule::problems(['regex' => '^/a/#b/café$', 'noindex' => true]))->toBe([])
        ->and(RobotsRule::from(['regex' => '^/café$', 'noindex' => true])->matches('/café', null))->toBeTrue();
});

it('reports a regex that cannot be evaluated as null, not as a match', function () {
    $rule = RobotsRule::from(['regex' => '^/x', 'noindex' => true]);

    // An invalid UTF-8 path makes preg_match fail under the u flag.
    expect($rule->matches("/\xff", null))->toBeNull();
});

it('keeps the directives of a rule', function () {
    $rule = RobotsRule::from(['url' => '/a', 'nofollow' => true]);

    expect($rule->noindex)->toBeFalse()
        ->and($rule->nofollow)->toBeTrue()
        ->and($rule->type)->toBe('url');
});
