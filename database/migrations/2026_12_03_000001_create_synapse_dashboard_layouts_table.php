<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synapse_dashboard_layouts', function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 64);
            $table->string('dashboard', 64);
            $table->json('widget_order');
            $table->json('hidden');
            $table->timestamps();

            $table->unique(['user_id', 'dashboard']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synapse_dashboard_layouts');
    }
};
