<?php

declare(strict_types=1);

use Tests\Support\Dashboard\AdminOnlyStat;
use Tests\Support\Dashboard\BrokenStat;
use Tests\Support\Dashboard\Invalid;
use Tests\Support\Dashboard\RecentOrders;
use Tests\Support\Dashboard\ReportsOnlyStat;
use Tests\Support\Dashboard\RevenueStat;
use Tests\Support\Dashboard\StatusChart;
use VmEngine\Synapse\Dashboard\InvalidWidgetException;
use VmEngine\Synapse\Dashboard\WidgetRegistry;

beforeEach(function () {
    $this->registry = new WidgetRegistry;
    foreach ([RevenueStat::class, StatusChart::class, RecentOrders::class, AdminOnlyStat::class, BrokenStat::class, ReportsOnlyStat::class] as $class) {
        registerShopWidget($this->registry, $class);
    }
});

it('finds a widget by its module.code id', function () {
    expect($this->registry->find('shop.revenue'))->toBeInstanceOf(RevenueStat::class)
        ->and($this->registry->find('shop.nope'))->toBeNull();
});

it('lists a dashboard by default order, then id', function () {
    $ids = array_map(fn ($widget): string => $widget->id(), $this->registry->forDashboard('home'));

    expect($ids)->toBe(['shop.admin_only', 'shop.revenue', 'shop.status', 'shop.recent', 'shop.broken']);
});

it('keeps dashboards apart and names them', function () {
    expect(array_map(fn ($widget): string => $widget->id(), $this->registry->forDashboard('reports')))->toBe(['shop.reports_only'])
        ->and($this->registry->forDashboard('missing'))->toBe([])
        ->and($this->registry->dashboards())->toBe(['home', 'reports']);
});

it('replaces a declaration when the same class registers again', function () {
    registerShopWidget($this->registry, RevenueStat::class);

    expect(count($this->registry->all()))->toBe(6);
});

it('rejects an invalid declaration', function (string $class, string $module, string $code, string $reason) {
    expect(fn () => (new WidgetRegistry)->register($class, $module, $code))
        ->toThrow(InvalidWidgetException::class, $reason);
})->with([
    'missing class' => ['Nope\\Missing', 'shop', 'x', 'class not found'],
    'not a widget' => [stdClass::class, 'shop', 'x', 'must extend'],
    'bad code' => [Invalid\BadKeyStat::class, 'shop', 'Bad-Key', 'snake_case'],
    'bad module' => [Invalid\BadModuleStat::class, 'Shop.Admin', 'x', 'snake_case'],
    'bad size' => [Invalid\BadSizeStat::class, 'shop', 'bad_size', 'size'],
    'no dashboards' => [Invalid\NoDashboardsStat::class, 'shop', 'none', 'dashboards'],
    'bad dashboard name' => [Invalid\BadDashboardNameStat::class, 'shop', 'bad_dash', 'dashboard'],
    'blank acl' => [Invalid\BlankAclStat::class, 'shop', 'blank_acl', 'acl'],
    'bad chart type' => [Invalid\BadChartType::class, 'shop', 'bad_type', 'chart type'],
]);

it('rejects a second class claiming an id', function () {
    expect(fn () => $this->registry->register(Invalid\DuplicateRevenueStat::class, 'shop', 'revenue'))
        ->toThrow(InvalidWidgetException::class, 'already declared');
});

it('loads keyed widgets from the compiled module config, with json overrides', function () {
    $registry = new WidgetRegistry;
    $registry->loadFromConfig([
        'shop' => ['id' => 'shop', 'widgets' => [
            'revenue' => ['class' => RevenueStat::class, 'label' => 'Sales', 'size' => 'lg', 'order' => 1],
            'status' => StatusChart::class,
        ]],
        'noise' => ['id' => 'noise'],
    ]);

    expect(array_keys($registry->all()))->toBe(['shop.revenue', 'shop.status'])
        ->and($registry->find('shop.revenue')->shownLabel())->toBe('Sales')
        ->and($registry->find('shop.revenue')->shownSize())->toBe('lg')
        ->and($registry->find('shop.status')->shownSize())->toBe('md');
});

it('rejects a widget declaration that is not a class string or an object with a class', function (mixed $declaration) {
    (new WidgetRegistry)->loadFromConfig(['shop' => ['id' => 'shop', 'widgets' => ['x' => $declaration]]]);
})->with([[['size' => 'sm']], [42], [['class' => RevenueStat::class, 'bogus' => 1]], [['class' => RevenueStat::class, 'size' => 'huge']]])
    ->throws(InvalidWidgetException::class);

it('rejects a legacy list of class names', function () {
    (new WidgetRegistry)->loadFromConfig(['shop' => ['id' => 'shop', 'widgets' => [RevenueStat::class]]]);
})->throws(InvalidWidgetException::class, 'keyed');

it('limits a dashboard to the codes apps.json lists, in that order, even off their own dashboards', function () {
    $registry = new WidgetRegistry;
    foreach ([RevenueStat::class, StatusChart::class, RecentOrders::class, ReportsOnlyStat::class] as $class) {
        registerShopWidget($registry, $class);
    }
    $registry->limitDashboards(['home' => ['shop.recent', ['code' => 'shop.reports_only', 'size' => 'full', 'label' => 'R'], 'shop.revenue']]);

    expect(array_map(fn ($w) => $w->id(), $registry->forDashboard('home')))->toBe(['shop.recent', 'shop.reports_only', 'shop.revenue'])
        ->and($registry->find('shop.reports_only')->shownSize())->toBe('full')
        ->and($registry->find('shop.reports_only')->shownLabel())->toBe('R')
        ->and(array_map(fn ($w) => $w->id(), $registry->forDashboard('reports')))->toBe(['shop.reports_only']);
});

it('shows everything when the dashboard list is empty', function () {
    $registry = new WidgetRegistry;
    registerShopWidget($registry, RevenueStat::class);
    $registry->limitDashboards(['home' => []]);

    expect(array_map(fn ($w) => $w->id(), $registry->forDashboard('home')))->toBe(['shop.revenue']);
});

it('refuses to override acl from apps.json', function () {
    $registry = new WidgetRegistry;
    registerShopWidget($registry, RevenueStat::class);
    $registry->limitDashboards(['home' => [['code' => 'shop.revenue', 'acl' => 'nope']]]);
})->throws(InvalidWidgetException::class, 'acl');

it('skips and reports unknown codes', function () {
    $registry = new WidgetRegistry;
    registerShopWidget($registry, RevenueStat::class);
    $registry->limitDashboards(['home' => ['shop.revenue', 'gone.widget']]);

    expect(array_map(fn ($w) => $w->id(), $registry->forDashboard('home')))->toBe(['shop.revenue'])
        ->and($registry->unknownCodes())->toBe([['dashboard' => 'home', 'code' => 'gone.widget']]);
});

it('rejects a malformed dashboard config', function (mixed $config) {
    $registry = new WidgetRegistry;
    registerShopWidget($registry, RevenueStat::class);
    $registry->limitDashboards($config);
})->with([[['Bad Name' => ['shop.x']]], [['home' => 'shop.x']], [['home' => ['not-a-code']]], [['home' => [['size' => 'sm']]]], [['home' => [['code' => 'shop.revenue', 'size' => 'huge']]]]])
    ->throws(InvalidWidgetException::class);
