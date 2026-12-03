<?php

declare(strict_types=1);

use VmEngine\Synapse\Dashboard\DashboardLayouts;
use VmEngine\Synapse\Models\DashboardLayout;

beforeEach(fn () => $this->layouts = new DashboardLayouts);

it('returns an empty layout for a guest or an unsaved dashboard', function () {
    expect($this->layouts->get(null, 'home'))->toBe(['rows' => [], 'hidden' => []])
        ->and($this->layouts->get('7', 'home'))->toBe(['rows' => [], 'hidden' => []]);
});

it('saves and reads rows, updating the same record', function () {
    $this->layouts->save('7', 'home', [['shop.status', 'shop.revenue'], ['shop.recent']], ['shop.old']);
    $this->layouts->save('7', 'home', [['shop.revenue']], []);

    expect($this->layouts->get('7', 'home'))->toBe(['rows' => [['shop.revenue']], 'hidden' => []])
        ->and(DashboardLayout::query()->count())->toBe(1)
        ->and(DashboardLayout::query()->first()->widget_order)->toBe(['shop.revenue']);
});

it('keeps users and dashboards apart', function () {
    $this->layouts->save('7', 'home', [['a.b']], []);
    $this->layouts->save('8', 'home', [['c.d']], []);
    $this->layouts->save('7', 'reports', [['e.f']], []);

    expect($this->layouts->get('7', 'home')['rows'])->toBe([['a.b']])
        ->and($this->layouts->get('8', 'home')['rows'])->toBe([['c.d']])
        ->and($this->layouts->get('7', 'reports')['rows'])->toBe([['e.f']]);
});

it('ignores a record written before rows existed', function () {
    DashboardLayout::query()->create(['user_id' => '7', 'dashboard' => 'home', 'widget_order' => ['a.b'], 'hidden' => ['c.d']]);

    expect($this->layouts->get('7', 'home'))->toBe(['rows' => [], 'hidden' => ['c.d']]);
});

it('resets a layout', function () {
    $this->layouts->save('7', 'home', [['a.b']], ['c.d']);

    $this->layouts->reset('7', 'home');

    expect($this->layouts->get('7', 'home'))->toBe(['rows' => [], 'hidden' => []]);
});

it('says whether the table exists', function () {
    expect($this->layouts->available())->toBeTrue();
});
