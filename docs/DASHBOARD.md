# Dashboard widgets

Modules declare dashboard widgets once; a page drops in `<x-synapse-dashboard name="home" />`. Users hide, show and reorder the widgets, saved per user and per dashboard.

## Declaring a widget

Extend one of four kinds and declare the class in `module.json` under a code (the key). A plain class name is enough; an object lets you configure the widget in JSON:

```json
"widgets": {
    "revenue": "SynApps\\Modules\\Shop\\Widgets\\RevenueWidget",
    "orders": { "class": "SynApps\\Modules\\Shop\\Widgets\\OrdersWidget", "label": "Open orders", "size": "lg", "order": 20, "dashboards": ["home", "sales"], "acl": "shop.orders" }
}
```

Only `class` is required. `label`, `size`, `order`, `dashboards` and `acl` override what the PHP class returns, so the class holds data and rendering and the JSON holds configuration. The widget id is `module.code` (`shop.revenue`); the same class can be declared under two codes.

```php
use VmEngine\Synapse\Dashboard\StatWidget;

final class RevenueWidget extends StatWidget
{
    public function value(): int { return Order::query()->sum('total'); }
    public function acl(): ?string { return 'shop.reports'; }
}
```

| Kind | Provides | Default size |
|---|---|---|
| `StatWidget` | `value()`, `icon()`, `color()`, `sublabel()`, `href()` (a stat tile) | `sm` |
| `ListWidget` | `rows()` of `title`, `subtitle`, `url`, `badge`; `emptyText()` (only `/path` and `http(s)` urls are kept) | `md` |
| `ChartWidget` | `type()` (`donut`, `pie`, `line`, `bar`), `series()`, `labels()`, `height()` | `md` |
| `CustomWidget` | `component()` (a Livewire component name), `props()` | `md` |

Every widget also has class defaults `label()` (the headline of its code), `dashboards()` (default `['home']`), `acl()` (default none), `order()` (default 100, lower first) and `size()` (`sm`, `md`, `lg`, `full`). A duplicate id from another class, or a legacy list-style `"widgets": [...]`, is rejected when the registry loads.

A module can also set `"widget_order"` at the top level of `module.json` (lower comes first, default 100). By default, stat tiles come first, grouped by module in rows of four, followed by the other widgets by module and then by each widget's `order`. An `apps.json` list keeps its own order.

## Choosing which widgets show

`synapps/config/apps.json` has a `dashboard` key (written empty by `synapps:setup` / `synapps:reconfig`) that lists the widget codes each dashboard shows:

```json
"dashboard": {
    "home": ["shop.revenue", { "code": "shop.orders", "size": "md", "label": "Orders" }]
}
```

- A dashboard with a non-empty list shows exactly those widgets, in that order, even if a widget's own `dashboards` omits it. Listed means allowed and default; users still hide and rearrange within the list.
- An empty or missing list shows every module widget (the default).
- Entries are a code or an object that overrides only `label` and `size` (applied to the widget wherever it shows). `acl` is set in `module.json` or the class and cannot be loosened here.
- Unknown codes are skipped and logged as a warning.

Precedence: class defaults, then `module.json`, then `apps.json`. Run `php artisan synapps:config` after editing either file.

## Showing a dashboard

```blade
<x-synapse-dashboard name="home" />
```

Any lowercase name works (`reports`, `sales-overview`); a widget appears on every dashboard it lists in `dashboards()`.

## Personalizing

A signed-in user gets a **Customize** button. In customize mode the widgets themselves become draggable (grab the handle on a tile):

- drop onto a row to join it at that position;
- drop onto a **New row** strip (between rows or below the last) to start a row of its own;
- drop into the **Hidden widgets** tray to hide a widget, or drag one out of the tray into a row to show it again. Each tile also has a hide button, and each tray entry a show button.

Widgets in a row share the width in proportion to their size (`sm` 1, `md` 2, `lg` 3, `full` 4), and rows stack on phones. **Reset layout** goes back to the defaults. The layout is stored as rows in `synapse_dashboard_layouts` (`php artisan migrate` adds the `rows` column), keyed by Laravel's `auth()->id()` and the dashboard name. Widgets the user never placed (for example from a newly installed module) are packed into extra rows at the end, four size units to a row. Until the migrations have run, the button is hidden and everyone sees the defaults.

## Access control

`acl()` is checked through `can_access()` when an auth package such as synapps-auth provides it; without one every widget shows. The dashboard depends on no auth package. A widget is re-authorized on every render, not just when the page loads.

## Charts

`<x-synapse-chart id="" type="donut|pie|line|bar" :series="[]" :labels="[]" :height="280" />` renders with apexcharts, imported lazily so pages without a chart never load it. Donut and pie take a flat number list; line and bar take `[['name' => 'Sales', 'data' => [1, 2]]]` plus x-axis `labels`. Empty or all-zero data shows an empty state.

Existing projects need the npm package and the refreshed JS: `npm install apexcharts@^7.8`, `php artisan synapps:patch --force`, `npm run build`.

## Errors

A widget whose `data()` throws is reported and shows "This widget could not be loaded." in its own panel; the rest of the dashboard keeps working. A `CustomWidget`'s Livewire component handles its own errors.

## Limits

Sizes are fixed (no resizing), layouts are per user only (no shared or role defaults) and widgets refresh when the page loads, not live.
