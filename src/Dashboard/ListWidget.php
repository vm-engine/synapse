<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Dashboard;

/** A titled panel of rows, e.g. recent items. */
abstract class ListWidget extends Widget
{
    /** @return list<array{title: string, subtitle?: string, url?: string, badge?: string}> */
    abstract public function rows(): array;

    public function emptyText(): string
    {
        return __('Nothing to show.');
    }

    final public function view(): string
    {
        return 'synapse::dashboard.list';
    }

    final public function data(): array
    {
        return [
            'label' => $this->shownLabel(),
            'rows' => array_map($this->safeRow(...), $this->rows()),
            'emptyText' => $this->emptyText(),
        ];
    }

    /**
     * A row link must be a site path or an http(s) URL; anything else (javascript:, data:) is dropped.
     *
     * @param  array{title: string, subtitle?: string, url?: string, badge?: string}  $row
     * @return array{title: string, subtitle?: string, url?: string, badge?: string}
     */
    private function safeRow(array $row): array
    {
        if (isset($row['url']) && preg_match('#^(/(?!/)|https?://)#i', $row['url']) !== 1) {
            unset($row['url']);
        }

        return $row;
    }
}
