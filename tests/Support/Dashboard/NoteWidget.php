<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard;

use VmEngine\Synapse\Dashboard\CustomWidget;

final class NoteWidget extends CustomWidget
{
    public function label(): string
    {
        return 'Note';
    }

    public function order(): int
    {
        return 50;
    }

    public function component(): string
    {
        return 'shop-note';
    }

    public function props(): array
    {
        return ['text' => 'hello'];
    }
}
