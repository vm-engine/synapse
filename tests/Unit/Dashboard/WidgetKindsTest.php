<?php

declare(strict_types=1);

use VmEngine\Synapse\Dashboard\ChartWidget;
use VmEngine\Synapse\Dashboard\CustomWidget;
use VmEngine\Synapse\Dashboard\ListWidget;
use VmEngine\Synapse\Dashboard\StatWidget;

/** A stat widget returning whatever value the test passes through the static slot. */
function statWithValue(mixed $value, bool $defined = true): StatWidget
{
    $widget = new class extends StatWidget
    {
        public static mixed $value = null;

        public function value(): string|int|float|null
        {
            return self::$value;
        }
    };
    $widget::$value = $value;

    return $defined ? $widget->define('shop', 'revenue') : $widget;
}

it('gets its identity and defaults from the registry definition', function () {
    $widget = statWithValue(1);

    expect($widget->id())->toBe('shop.revenue')
        ->and($widget->module())->toBe('shop')
        ->and($widget->code())->toBe('revenue')
        ->and($widget->shownLabel())->toBe('Revenue')
        ->and($widget->shownDashboards())->toBe(['home'])
        ->and($widget->shownAcl())->toBeNull()
        ->and($widget->shownOrder())->toBe(100)
        ->and($widget->shownSize())->toBe('sm')
        ->and($widget->view())->toBe('synapse::dashboard.stat');
});

it('lets json overrides win over the class defaults', function () {
    $widget = statWithValue(1)->define('shop', 'revenue', ['label' => 'Sales', 'size' => 'lg', 'order' => 3, 'dashboards' => ['reports'], 'acl' => 'shop.view']);

    expect($widget->shownLabel())->toBe('Sales')
        ->and($widget->shownSize())->toBe('lg')
        ->and($widget->shownOrder())->toBe(3)
        ->and($widget->shownDashboards())->toBe(['reports'])
        ->and($widget->shownAcl())->toBe('shop.view')
        ->and($widget->data()['label'])->toBe('Sales');
});

it('applies later overrides on top (apps.json over module.json)', function () {
    $widget = statWithValue(1)->define('shop', 'revenue', ['size' => 'lg'])->withOverrides(['size' => 'full']);

    expect($widget->shownSize())->toBe('full');
});

it('refuses to be used before it is defined', function () {
    statWithValue(1, defined: false)->id();
})->throws(LogicException::class);

it('formats stat values', function (mixed $value, string $shown) {
    expect(statWithValue($value)->data()['value'])->toBe($shown);
})->with([
    'integer' => [1234567, '1,234,567'],
    'float' => [12.5, '12.50'],
    'string kept as is' => ['Rp 1,5 jt', 'Rp 1,5 jt'],
    'null' => [null, '-'],
]);

it('carries the stat tile attributes', function () {
    $data = statWithValue(3)->data();

    expect($data)->toMatchArray(['label' => 'Revenue', 'icon' => 'ph ph-chart-bar', 'color' => 'gray', 'sublabel' => null, 'href' => null]);
});

it('keeps only safe list row urls', function () {
    $widget = new class extends ListWidget
    {
        public function rows(): array
        {
            return [
                ['title' => 'Relative', 'url' => '/orders/1'],
                ['title' => 'Absolute', 'url' => 'https://example.test/x', 'subtitle' => 'Today', 'badge' => 'New'],
                ['title' => 'Script', 'url' => 'javascript:alert(1)'],
                ['title' => 'No link'],
            ];
        }
    };

    $rows = $widget->define('shop', 'recent')->data()['rows'];

    expect($widget->view())->toBe('synapse::dashboard.list')
        ->and($widget->size())->toBe('md')
        ->and($rows[0]['url'])->toBe('/orders/1')
        ->and($rows[1])->toMatchArray(['url' => 'https://example.test/x', 'subtitle' => 'Today', 'badge' => 'New'])
        ->and($rows[2])->not->toHaveKey('url')
        ->and($rows[3])->not->toHaveKey('url');
});

it('describes a chart', function () {
    $widget = new class extends ChartWidget
    {
        public function type(): string
        {
            return 'donut';
        }

        public function series(): array
        {
            return [3, 5];
        }

        public function labels(): array
        {
            return ['Open', 'Closed'];
        }
    };

    $widget->define('shop', 'status');

    expect($widget->view())->toBe('synapse::dashboard.chart')
        ->and($widget->data())->toBe(['label' => 'Status', 'id' => 'shop.status', 'type' => 'donut', 'series' => [3, 5], 'labels' => ['Open', 'Closed'], 'height' => 280]);
});

it('describes a custom widget', function () {
    $widget = new class extends CustomWidget
    {
        public function component(): string
        {
            return 'shop::note';
        }

        public function props(): array
        {
            return ['text' => 'hi'];
        }
    };

    $widget->define('shop', 'note');

    expect($widget->view())->toBe('synapse::dashboard.custom')
        ->and($widget->data())->toBe(['label' => 'Note', 'livewire' => 'shop::note', 'props' => ['text' => 'hi']]);
});
