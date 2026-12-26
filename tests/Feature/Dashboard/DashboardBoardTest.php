<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\Support\Dashboard\AdminOnlyStat;
use Tests\Support\Dashboard\RecentOrders;
use Tests\Support\Dashboard\ReportsOnlyStat;
use Tests\Support\Dashboard\RevenueStat;
use Tests\Support\Dashboard\StatusChart;
use VmEngine\Synapse\Dashboard\DashboardLayouts;
use VmEngine\Synapse\Livewire\DashboardBoard;
use VmEngine\Synapse\Livewire\DashboardWidgetHost;
use VmEngine\Synapse\Models\DashboardLayout;

beforeEach(function () {
    registerSynapseComponents();
    bindDashboard([RevenueStat::class, StatusChart::class, RecentOrders::class, AdminOnlyStat::class, ReportsOnlyStat::class], fn (?string $acl): bool => $acl !== 'shop.admin');
    $this->actAs = fn (int $id = 7) => test()->actingAs((new User)->forceFill(['id' => $id]));
    $this->board = fn (string $name = 'home') => Livewire::test(DashboardBoard::class, ['name' => $name]);
    $this->rows = fn ($component): array => array_map(fn (array $row): array => array_column($row, 'id'), $component->instance()->layout['rows']);
    $this->hidden = fn ($component): array => array_column($component->instance()->layout['hidden'], 'id');
    $this->customizing = fn () => ($this->board)()->call('toggleCustomize');
});

it('lists the accessible widgets as default rows for a guest, without customizing', function () {
    $board = ($this->board)();

    expect(($this->rows)($board))->toBe([['shop.revenue'], ['shop.status', 'shop.recent']])
        ->and($board->instance()->canCustomize())->toBeFalse();

    $board->call('toggleCustomize')->assertSet('customizing', false);
});

it('opens customize mode with new-row strips and a hidden tray', function () {
    ($this->actAs)();

    ($this->board)()
        ->assertDontSee('Reset layout')
        ->call('toggleCustomize')
        ->assertSet('customizing', true)
        ->assertSee('Reset layout')
        ->assertSee('New row')
        ->assertSee('Hidden widgets')
        ->assertSeeHtml('wire:sort:group-id="row-0"')
        ->assertSeeHtml('wire:sort:group-id="new-2"')
        ->assertSeeHtml('wire:sort:group-id="hidden"')
        ->call('toggleCustomize')
        ->assertSet('customizing', false)
        ->assertDontSeeHtml('wire:sort:group-id');
});

it('moves a widget inside its row', function () {
    ($this->actAs)();
    $board = ($this->customizing)()->call('moveWidget', 'shop.status', 1, 'row-1');

    expect(($this->rows)($board))->toBe([['shop.revenue'], ['shop.recent', 'shop.status']]);
});

it('moves a widget into another row, removing the row it empties', function () {
    ($this->actAs)();
    $board = ($this->customizing)()->call('moveWidget', 'shop.revenue', 1, 'row-1');

    expect(($this->rows)($board))->toBe([['shop.status', 'shop.revenue', 'shop.recent']]);
});

it('starts a new row where a widget is dropped on a new-row strip', function () {
    ($this->actAs)();

    $top = ($this->customizing)()->call('moveWidget', 'shop.status', 0, 'new-0');
    expect(($this->rows)($top))->toBe([['shop.status'], ['shop.revenue'], ['shop.recent']]);

    // The saved layout now has three rows, so new-3 is the strip below the last one.
    $bottom = ($this->customizing)()->call('moveWidget', 'shop.revenue', 0, 'new-3');
    expect(($this->rows)($bottom))->toBe([['shop.status'], ['shop.recent'], ['shop.revenue']]);
});

it('drops the old row when its last widget moves to a new row', function () {
    ($this->actAs)();
    $board = ($this->customizing)()->call('moveWidget', 'shop.revenue', 0, 'new-2');

    expect(($this->rows)($board))->toBe([['shop.status', 'shop.recent'], ['shop.revenue']]);
});

it('hides a widget into the tray and brings it back', function () {
    ($this->actAs)();
    $board = ($this->customizing)()->call('moveWidget', 'shop.status', 0, 'hidden');

    expect(($this->hidden)($board))->toBe(['shop.status'])
        ->and(($this->rows)($board))->toBe([['shop.revenue'], ['shop.recent']])
        ->and(DashboardLayout::query()->where('user_id', '7')->where('dashboard', 'home')->first()->hidden)->toBe(['shop.status']);

    $board->call('moveWidget', 'shop.status', 0, 'row-0');

    expect(($this->hidden)($board))->toBe([])
        ->and(($this->rows)($board))->toBe([['shop.status', 'shop.revenue'], ['shop.recent']]);
});

it('hides and shows through the tile buttons', function () {
    ($this->actAs)();
    $board = ($this->customizing)()->call('hide', 'shop.status');

    expect(($this->hidden)($board))->toBe(['shop.status']);

    $board->call('show', 'shop.status');

    expect(($this->hidden)($board))->toBe([])
        ->and(($this->rows)($board))->toBe([['shop.revenue'], ['shop.recent'], ['shop.status']]);
});

it('resets the layout', function () {
    ($this->actAs)();
    $board = ($this->customizing)()->call('moveWidget', 'shop.status', 0, 'hidden')->call('resetLayout');

    expect(DashboardLayout::query()->count())->toBe(0)
        ->and(($this->rows)($board))->toBe([['shop.revenue'], ['shop.status', 'shop.recent']]);
});

it('rejects widgets that are unknown, not on this dashboard, or not allowed', function (string $id) {
    ($this->actAs)();

    ($this->customizing)()->call('moveWidget', $id, 0, 'row-0')->assertStatus(404);

    expect(DashboardLayout::query()->count())->toBe(0);
})->with(['shop.nope', 'shop.reports_only', 'shop.admin_only']);

it('rejects a malformed or out-of-range target', function (string $target) {
    ($this->actAs)();

    ($this->customizing)()->call('moveWidget', 'shop.revenue', 0, $target)->assertStatus(404);

    expect(DashboardLayout::query()->count())->toBe(0);
})->with(['bogus', 'row-9', 'new-9', 'row--1']);

it('forbids saving without a signed-in user', function () {
    ($this->board)()->call('moveWidget', 'shop.status', 0, 'hidden')->assertStatus(403);

    expect(DashboardLayout::query()->count())->toBe(0);
});

it('keeps users and named dashboards apart', function () {
    (new DashboardLayouts)->save('8', 'home', [['shop.recent'], ['shop.revenue', 'shop.status']], []);
    ($this->actAs)(7);
    $mine = ($this->board)();
    ($this->actAs)(8);
    $theirs = ($this->board)();

    expect(($this->rows)($mine))->toBe([['shop.revenue'], ['shop.status', 'shop.recent']])
        ->and(($this->rows)($theirs))->toBe([['shop.recent'], ['shop.revenue', 'shop.status']])
        ->and(($this->rows)(($this->board)('reports')))->toBe([['shop.reports_only']]);
});

it('renders through the Blade component', function () {
    expect(Blade::render('<x-synapse-dashboard name="home" />'))->toContain('wire:id');
});

it('stretches stat tiles to the height of their row', function () {
    Livewire::withoutLazyLoading()->test(DashboardWidgetHost::class, ['dashboard' => 'home', 'widgetId' => 'shop.revenue'])
        ->assertSeeHtml('class="flex grow flex-col"')
        ->assertSeeHtml('syn-stat-tile-bordered grow');

    expect(($this->board)()->html())->not->toContain('items-start');
});
