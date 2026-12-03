<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use VmEngine\Synapse\Dashboard\DashboardLayouts;
use VmEngine\Synapse\Dashboard\DashboardResolver;
use VmEngine\Synapse\Dashboard\Widget;

/**
 * A named dashboard: rows of lazily loaded widgets, plus a customize mode where a signed-in user drags
 * the widgets themselves between rows, onto a "new row" strip or into a hidden tray. Layouts are saved
 * per user (Laravel's auth()->id()) and per dashboard; every move re-checks that the widget is one the
 * user may see on this dashboard and that the drop target exists.
 *
 * @property-read array{rows: list<list<array{id: string, label: string, size: string}>>, hidden: list<array{id: string, label: string, size: string}>} $layout
 */
class DashboardBoard extends Component
{
    #[Locked]
    public string $name = 'home';

    public bool $customizing = false;

    public function mount(string $name = 'home'): void
    {
        $this->name = $name;
    }

    /** @return array{rows: list<list<array{id: string, label: string, size: string}>>, hidden: list<array{id: string, label: string, size: string}>} */
    #[Computed]
    public function layout(): array
    {
        $layout = app(DashboardResolver::class)->layout($this->name, $this->userId());
        $tile = fn (Widget $widget): array => ['id' => $widget->id(), 'label' => $widget->shownLabel(), 'size' => $widget->shownSize()];

        return [
            'rows' => array_map(fn (array $row): array => array_map($tile, $row), $layout['rows']),
            'hidden' => array_map($tile, $layout['hidden']),
        ];
    }

    public function canCustomize(): bool
    {
        return $this->userId() !== null
            && app(DashboardLayouts::class)->available()
            && ($this->layout['rows'] !== [] || $this->layout['hidden'] !== []);
    }

    public function toggleCustomize(): void
    {
        $this->customizing = $this->canCustomize() && ! $this->customizing;
    }

    /**
     * wire:sort handler for every list in the group (Livewire passes item, position, destination group).
     * $target is "row-N" (join row N at $position), "new-N" (start a new row before row N; N = the row
     * count appends) or "hidden" (the tray).
     */
    public function moveWidget(string $id, int $position, string $target): void
    {
        [$rows, $hidden] = $this->current($id);

        $rows = array_map(fn (array $row): array => array_values(array_diff($row, [$id])), $rows);
        $hidden = array_values(array_diff($hidden, [$id]));

        if ($target === 'hidden') {
            $hidden[] = $id;
        } elseif (preg_match('/^row-(\d+)$/', $target, $match) === 1 && isset($rows[(int) $match[1]])) {
            array_splice($rows[(int) $match[1]], max(0, min($position, count($rows[(int) $match[1]]))), 0, [$id]);
        } elseif (preg_match('/^new-(\d+)$/', $target, $match) === 1 && (int) $match[1] <= count($rows)) {
            array_splice($rows, (int) $match[1], 0, [[$id]]);
        } else {
            abort(404);
        }

        $this->persist(array_values(array_filter($rows)), $hidden);
    }

    public function hide(string $id): void
    {
        $this->moveWidget($id, 0, 'hidden');
    }

    public function show(string $id): void
    {
        $this->moveWidget($id, 0, 'new-'.count($this->layout['rows']));
    }

    public function resetLayout(): void
    {
        abort_unless($this->canCustomize(), 403);

        app(DashboardLayouts::class)->reset((string) $this->userId(), $this->name);
        unset($this->layout);
    }

    public function render(): View
    {
        return view('synapse::livewire.dashboard-board');
    }

    /**
     * The visible rows and the hidden ids as they stand, after checking that the user may customize and
     * that $id is one of their widgets on this dashboard.
     *
     * @return array{0: list<list<string>>, 1: list<string>}
     */
    private function current(string $id): array
    {
        abort_unless($this->canCustomize(), 403);

        $layout = $this->layout;
        $rows = array_map(fn (array $row): array => array_column($row, 'id'), $layout['rows']);
        $hidden = array_column($layout['hidden'], 'id');

        abort_unless(in_array($id, [...array_merge(...$rows ?: [[]]), ...$hidden], true), 404);

        return [$rows, $hidden];
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<string>  $hidden
     */
    private function persist(array $rows, array $hidden): void
    {
        app(DashboardLayouts::class)->save((string) $this->userId(), $this->name, $rows, $hidden);
        unset($this->layout);
    }

    private function userId(): ?string
    {
        $id = Auth::id();

        return $id === null ? null : (string) $id;
    }
}
