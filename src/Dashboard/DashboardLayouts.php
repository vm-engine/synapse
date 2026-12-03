<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Dashboard;

use Illuminate\Support\Facades\Schema;
use VmEngine\Synapse\Models\DashboardLayout;

/** Reads and writes a user's dashboard layout. The user id is Laravel's own auth()->id(), as a string. */
final class DashboardLayouts
{
    /** False until the host has run the synapse migrations; customizing is hidden meanwhile. */
    public function available(): bool
    {
        return Schema::hasTable('synapse_dashboard_layouts');
    }

    /** @return array{rows: list<list<string>>, hidden: list<string>} */
    public function get(?string $userId, string $dashboard): array
    {
        $empty = ['rows' => [], 'hidden' => []];

        if ($userId === null || ! $this->available()) {
            return $empty;
        }

        $record = DashboardLayout::query()->where('user_id', $userId)->where('dashboard', $dashboard)->first();

        if ($record === null) {
            return $empty;
        }

        return [
            'rows' => array_values(array_map(
                fn (mixed $row): array => array_values(array_map('strval', (array) $row)),
                $record->rows ?? [],
            )),
            'hidden' => array_values(array_map('strval', $record->hidden)),
        ];
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<string>  $hidden
     */
    public function save(string $userId, string $dashboard, array $rows, array $hidden): void
    {
        DashboardLayout::query()->updateOrCreate(
            ['user_id' => $userId, 'dashboard' => $dashboard],
            ['rows' => $rows, 'widget_order' => array_merge(...$rows ?: [[]]), 'hidden' => $hidden],
        );
    }

    public function reset(string $userId, string $dashboard): void
    {
        DashboardLayout::query()->where('user_id', $userId)->where('dashboard', $dashboard)->delete();
    }
}
