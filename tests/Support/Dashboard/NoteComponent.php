<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard;

use Livewire\Component;

final class NoteComponent extends Component
{
    public string $text = '';

    public function mount(string $text = ''): void
    {
        $this->text = $text;
    }

    public function render(): string
    {
        return '<div>Note: {{ $text }}</div>';
    }
}
