<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('synapse_dashboard_layouts', function (Blueprint $table) {
            $table->json('rows')->nullable()->after('widget_order');
        });
    }

    public function down(): void
    {
        Schema::table('synapse_dashboard_layouts', function (Blueprint $table) {
            $table->dropColumn('rows');
        });
    }
};
