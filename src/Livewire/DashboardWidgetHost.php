<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;
use VmEngine\Synapse\Dashboard\DashboardResolver;
use VmEngine\Synapse\Dashboard\Widget;
use VmEngine\Synapse\Dashboard\WidgetRegistry;

/**
 * One dashboard widget, mounted lazily so a slow widget never blocks the page. The ids are locked and
 * the widget is looked up and authorized again here, so a tampered request renders nothing. A widget
 * whose data() throws shows an inline error and is reported; the dashboard keeps working.
 */
class DashboardWidgetHost extends Component
{
    #[Locked]
    public string $dashboard = 'home';

    #[Locked]
    public string $widgetId = '';

    public function mount(string $dashboard = 'home', string $widgetId = ''): void
    {
        $this->dashboard = $dashboard;
        $this->widgetId = $widgetId;
    }

    public function placeholder(): string
    {
        return '<div class="space-y-3 rounded-2xl border border-gray-200 px-5 py-4 dark:border-gray-800"><div class="h-4 w-1/3 animate-pulse rounded bg-gray-100 dark:bg-gray-800"></div><div class="h-16 animate-pulse rounded bg-gray-100 dark:bg-gray-800"></div></div>';
    }

    public function render(): View
    {
        $widget = $this->widget();

        if ($widget === null) {
            return view('synapse::livewire.dashboard-widget-host', ['state' => 'missing', 'label' => '', 'kindView' => '', 'data' => []]);
        }

        try {
            $data = $widget->data();
        } catch (Throwable $exception) {
            report($exception);

            return view('synapse::livewire.dashboard-widget-host', ['state' => 'error', 'label' => $widget->shownLabel(), 'kindView' => '', 'data' => []]);
        }

        return view('synapse::livewire.dashboard-widget-host', ['state' => 'ok', 'label' => $widget->shownLabel(), 'kindView' => $widget->view(), 'data' => $data]);
    }

    private function widget(): ?Widget
    {
        $widget = app(WidgetRegistry::class)->find($this->widgetId);

        if ($widget === null || ! in_array($this->dashboard, $widget->shownDashboards(), true)) {
            return null;
        }

        return app(DashboardResolver::class)->allows($widget->shownAcl()) ? $widget : null;
    }
}
