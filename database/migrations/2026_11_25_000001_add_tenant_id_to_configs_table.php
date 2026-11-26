<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * dbconf() values per tenant. 0 is the central (global) row: a real value, unlike NULL, so the
 * unique index also stops duplicate central rows. Existing rows become central.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->default(0)->after('id');
        });

        Schema::table('configs', function (Blueprint $table) {
            $table->dropUnique(['group', 'key']);
            $table->unique(['group', 'key', 'tenant_id']);
        });
    }

    public function down(): void
    {
        DB::table('configs')->where('tenant_id', '!=', 0)->delete();

        Schema::table('configs', function (Blueprint $table) {
            $table->dropUnique(['group', 'key', 'tenant_id']);
            $table->unique(['group', 'key']);
        });

        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn('tenant_id');
        });
    }
};
