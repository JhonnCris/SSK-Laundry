<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('inventory_items', 'is_sellable')) {
            return;
        }

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->boolean('is_sellable')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropColumn('is_sellable');
        });
    }
};
