<?php

declare(strict_types=1);

use Livewire\Livewire;
use Tests\Support\Dashboard\AdminOnlyStat;
use Tests\Support\Dashboard\BrokenStat;
use Tests\Support\Dashboard\NoteWidget;
use Tests\Support\Dashboard\RecentOrders;
use Tests\Support\Dashboard\ReportsOnlyStat;
use Tests\Support\Dashboard\RevenueStat;
use Tests\Support\Dashboard\StatusChart;
use VmEngine\Synapse\Livewire\DashboardWidgetHost;

beforeEach(function () {
    registerSynapseComponents();
    bindDashboard([RevenueStat::class, StatusChart::class, RecentOrders::class, NoteWidget::class, BrokenStat::class, AdminOnlyStat::class, ReportsOnlyStat::class], fn (?string $acl): bool => $acl !== 'shop.admin');
    $this->host = fn (string $id, string $dashboard = 'home') => Livewire::test(DashboardWidgetHost::class, ['dashboard' => $dashboard, 'widgetId' => $id]);
});

it('renders a stat widget', function () {
    ($this->host)('shop.revenue')->assertSee('Revenue')->assertSee('1,500,000');
});

it('renders a chart widget with its title and chart host', function () {
    ($this->host)('shop.status')->assertSee('Status')->assertSeeHtml('synapseChart(');
});

it('renders a list widget with safe links', function () {
    ($this->host)('shop.recent')
        ->assertSee('Recent orders')
        ->assertSee('Order #1')
        ->assertSee('New')
        ->assertSeeHtml('href="/orders/1"')
        ->assertSee('Order #2');
});

it('renders a custom widget through its Livewire component', function () {
    ($this->host)('shop.note')->assertSee('Note: hello');
});

it('shows an inline error and keeps the page alive when a widget throws', function () {
    ($this->host)('shop.broken')->assertSee('Broken')->assertSee('This widget could not be loaded.');
});

it('renders nothing for an unknown widget, one on another dashboard, or one the user may not see', function (string $id, string $dashboard, string $absent) {
    ($this->host)($id, $dashboard)->assertDontSee($absent)->assertDontSee('This widget could not be loaded.');
})->with([
    'unknown id' => ['shop.nope', 'home', 'Revenue'],
    'wrong dashboard' => ['shop.revenue', 'reports', 'Revenue'],
    'acl denied' => ['shop.admin_only', 'home', 'Admin only'],
]);
