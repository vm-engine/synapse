<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One user's arrangement of one dashboard: the widget ids in order and the hidden ones.
 *
 * @property int $id
 * @property string $user_id
 * @property string $dashboard
 * @property array<int, string> $widget_order
 * @property array<int, array<int, string>>|null $rows
 * @property array<int, string> $hidden
 */
class DashboardLayout extends Model
{
    protected $table = 'synapse_dashboard_layouts';

    protected $fillable = ['user_id', 'dashboard', 'widget_order', 'rows', 'hidden'];

    protected $casts = ['widget_order' => 'array', 'rows' => 'array', 'hidden' => 'array'];
}
