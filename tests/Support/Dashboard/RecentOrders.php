<?php

declare(strict_types=1);

namespace Tests\Support\Dashboard;

use VmEngine\Synapse\Dashboard\ListWidget;

final class RecentOrders extends ListWidget
{
    public function label(): string
    {
        return 'Recent orders';
    }

    public function order(): int
    {
        return 30;
    }

    public function rows(): array
    {
        return [
            ['title' => 'Order #1', 'subtitle' => 'Today', 'url' => '/orders/1', 'badge' => 'New'],
            ['title' => 'Order #2'],
        ];
    }
}
