<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Dashboard;

use Closure;

/**
 * What one user sees on a dashboard: the registered widgets, filtered by acl, in the user's order.
 * The acl check is can_access() when an auth package provides it (like the sidebar nav) and
 * "allowed" otherwise, so the dashboard has no dependency on synapps-auth.
 */
final class DashboardResolver
{
    /** @param  (Closure(?string): bool)|null  $access  replaces the can_access() check (tests, custom auth) */
    public function __construct(
        private readonly WidgetRegistry $registry,
        private readonly DashboardLayouts $layouts,
        private readonly ?Closure $access = null,
    ) {}

    /** @return list<Widget> the widgets the current user may see, in default order */
    public function accessible(string $dashboard): array
    {
        return array_values(array_filter(
            $this->registry->forDashboard($dashboard),
            fn (Widget $widget): bool => $this->allows($widget->shownAcl()),
        ));
    }

    /** Grid units a widget takes in a row of four. */
    private const UNITS = ['sm' => 1, 'md' => 2, 'lg' => 3, 'full' => 4];

    /**
     * The dashboard as the user sees it: saved rows (only widgets they may still see), then every widget
     * they never placed packed into extra rows (stat tiles first, grouped by module), plus the hidden ones. Ids that no
     * longer exist or are not accessible are ignored, and empty rows disappear.
     *
     * @return array{rows: list<list<Widget>>, hidden: list<Widget>}
     */
    public function layout(string $dashboard, ?string $userId): array
    {
        $remaining = [];
        foreach ($this->accessible($dashboard) as $widget) {
            $remaining[$widget->id()] = $widget;
        }

        $saved = $this->layouts->get($userId, $dashboard);

        $hidden = [];
        foreach ($saved['hidden'] as $id) {
            if (isset($remaining[$id])) {
                $hidden[] = $remaining[$id];
                unset($remaining[$id]);
            }
        }

        $rows = [];
        foreach ($saved['rows'] as $ids) {
            $row = [];
            foreach ($ids as $id) {
                if (isset($remaining[$id])) {
                    $row[] = $remaining[$id];
                    unset($remaining[$id]);
                }
            }

            if ($row !== []) {
                $rows[] = $row;
            }
        }

        return ['rows' => [...$rows, ...$this->pack(array_values($remaining))], 'hidden' => $hidden];
    }

    /**
     * Stat tiles first, then everything else in default order.
     *
     * @param  list<Widget>  $widgets  in default order
     * @return list<list<Widget>>
     */
    private function pack(array $widgets): array
    {
        $isStat = fn (Widget $widget): bool => $widget instanceof StatWidget && $widget->shownSize() === 'sm';

        return [
            ...$this->packStats(array_values(array_filter($widgets, $isStat))),
            ...$this->packBySize(array_values(array_filter($widgets, fn (Widget $widget): bool => ! $isStat($widget)))),
        ];
    }

    /**
     * Rows of four tiles, a module's tiles kept together: a group that does not fit starts the next
     * row, unless that would leave a single tile behind, in which case it fills the gap.
     *
     * @param  list<Widget>  $widgets
     * @return list<list<Widget>>
     */
    private function packStats(array $widgets): array
    {
        $groups = [];
        foreach ($widgets as $widget) {
            $groups[$widget->module()][] = $widget;
        }

        $rows = [];
        $row = [];
        foreach ($groups as $group) {
            if (count($row) >= 2 && count($row) + count($group) > 4) {
                $rows[] = $row;
                $row = [];
            }

            foreach ($group as $widget) {
                if (count($row) === 4) {
                    $rows[] = $row;
                    $row = [];
                }

                $row[] = $widget;
            }
        }

        if ($row === []) {
            return $rows;
        }

        // Never end on a lone tile when the row above can spare one.
        $last = count($rows) - 1;
        if (count($row) === 1 && $last >= 0 && count($rows[$last]) > 2) {
            array_unshift($row, ...array_splice($rows[$last], -1));
        }

        return [...$rows, $row];
    }

    /**
     * @param  list<Widget>  $widgets  in default order
     * @return list<list<Widget>>
     */
    private function packBySize(array $widgets): array
    {
        $rows = [];
        $row = [];
        $used = 0;

        foreach ($widgets as $widget) {
            $units = self::UNITS[$widget->shownSize()];

            if ($row !== [] && $used + $units > 4) {
                $rows[] = $row;
                $row = [];
                $used = 0;
            }

            $row[] = $widget;
            $used += $units;
        }

        return $row === [] ? $rows : [...$rows, $row];
    }

    public function allows(?string $acl): bool
    {
        if ($acl === null) {
            return true;
        }

        $check = $this->access ?? fn (?string $permission): bool => ! function_exists('can_access') || can_access($permission);

        return $check($acl);
    }
}
