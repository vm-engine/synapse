<?php

declare(strict_types=1);

use Tests\Support\Dashboard\AdminOnlyStat;
use Tests\Support\Dashboard\BrokenStat;
use Tests\Support\Dashboard\RecentOrders;
use Tests\Support\Dashboard\ReportsOnlyStat;
use Tests\Support\Dashboard\RevenueStat;
use Tests\Support\Dashboard\StatusChart;
use VmEngine\Synapse\Dashboard\DashboardLayouts;
use VmEngine\Synapse\Dashboard\DashboardResolver;
use VmEngine\Synapse\Dashboard\WidgetRegistry;

beforeEach(function () {
    $registry = new WidgetRegistry;
    foreach ([RevenueStat::class, StatusChart::class, RecentOrders::class, AdminOnlyStat::class, BrokenStat::class, ReportsOnlyStat::class] as $class) {
        registerShopWidget($registry, $class);
    }

    $this->layouts = new DashboardLayouts;
    $this->resolver = fn (?Closure $access = null) => new DashboardResolver($registry, $this->layouts, $access ?? fn () => true);
    $this->rowIds = fn (array $rows): array => array_map(fn (array $row): array => array_map(fn ($widget): string => $widget->id(), $row), $rows);
    $this->ids = fn (array $widgets): array => array_map(fn ($widget): string => $widget->id(), $widgets);
});

it('lists the accessible widgets in default order', function () {
    expect(($this->ids)(($this->resolver)()->accessible('home')))->toBe(['shop.admin_only', 'shop.revenue', 'shop.status', 'shop.recent', 'shop.broken']);
});

it('filters by acl through the access check, never asking for a widget without one', function () {
    $asked = [];
    $resolver = ($this->resolver)(function (?string $acl) use (&$asked): bool {
        $asked[] = $acl;

        return $acl !== 'shop.admin';
    });

    expect(($this->ids)($resolver->accessible('home')))->not->toContain('shop.admin_only')
        ->and($asked)->toBe(['shop.admin']);
});

it('packs the default rows by size, four units to a row', function () {
    $layout = ($this->resolver)()->layout('home', null);

    expect(($this->rowIds)($layout['rows']))->toBe([['shop.admin_only', 'shop.revenue', 'shop.status'], ['shop.recent', 'shop.broken']])
        ->and($layout['hidden'])->toBe([]);
});

it('applies saved rows and hidden widgets, ignoring unknown ids and dropping empty rows', function () {
    $this->layouts->save('7', 'home', [['shop.recent', 'gone.widget'], ['gone.other'], ['shop.revenue']], ['shop.status', 'gone.hidden']);

    $layout = ($this->resolver)()->layout('home', '7');

    expect(($this->rowIds)($layout['rows']))->toBe([['shop.recent'], ['shop.revenue'], ['shop.admin_only', 'shop.broken']])
        ->and(($this->ids)($layout['hidden']))->toBe(['shop.status']);
});

it('keeps a widget out of the rows when it is hidden', function () {
    $this->layouts->save('7', 'home', [['shop.revenue', 'shop.status']], ['shop.status']);

    $layout = ($this->resolver)()->layout('home', '7');

    expect(($this->rowIds)($layout['rows']))->not->toContain(['shop.revenue', 'shop.status'])
        ->and(($this->ids)($layout['hidden']))->toBe(['shop.status']);
});

it('never reveals a widget the user may not see, even when saved', function () {
    $this->layouts->save('7', 'home', [['shop.admin_only', 'shop.revenue']], ['shop.admin_only']);

    $layout = ($this->resolver)(fn (?string $acl): bool => $acl !== 'shop.admin')->layout('home', '7');

    expect(array_merge(...($this->rowIds)($layout['rows'])))->not->toContain('shop.admin_only')
        ->and($layout['hidden'])->toBe([]);
});

it('keeps dashboards apart', function () {
    $this->layouts->save('7', 'home', [['shop.revenue']], []);

    expect(($this->rowIds)(($this->resolver)()->layout('reports', '7')['rows']))->toBe([['shop.reports_only']]);
});

it('allows a widget without acl and uses the acl check otherwise', function () {
    $resolver = ($this->resolver)(fn (?string $acl): bool => $acl === 'ok');

    expect($resolver->allows(null))->toBeTrue()
        ->and($resolver->allows('ok'))->toBeTrue()
        ->and($resolver->allows('nope'))->toBeFalse();
});

it('respects an apps.json allow-list and order for the default rows', function () {
    $registry = new WidgetRegistry;
    foreach ([RevenueStat::class, StatusChart::class, RecentOrders::class] as $class) {
        registerShopWidget($registry, $class);
    }
    $registry->limitDashboards(['home' => ['shop.recent', 'shop.revenue']]);
    $resolver = new DashboardResolver($registry, new DashboardLayouts, fn () => true);

    expect(array_map(fn (array $row): array => array_map(fn ($widget): string => $widget->id(), $row), $resolver->layout('home', null)['rows']))
        ->toBe([['shop.recent', 'shop.revenue']]);
});

it('still enforces acl on a widget the config lists', function () {
    $registry = new WidgetRegistry;
    registerShopWidget($registry, AdminOnlyStat::class);
    $registry->limitDashboards(['home' => ['shop.admin_only']]);
    $resolver = new DashboardResolver($registry, new DashboardLayouts, fn (?string $acl): bool => $acl !== 'shop.admin');

    expect($resolver->layout('home', null)['rows'])->toBe([]);
});
