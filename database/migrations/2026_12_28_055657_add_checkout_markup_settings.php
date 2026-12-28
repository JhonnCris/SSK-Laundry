<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('checkout_pricing', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->decimal('markup_percent', 5, 2)->default(0);
        });
        DB::table('checkout_pricing')->insert(['id' => 1, 'markup_percent' => 0]);

        Schema::table('laundry_transactions', function (Blueprint $table): void {
            $table->decimal('markup_percent', 5, 2)->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('laundry_transactions', function (Blueprint $table): void {
            $table->dropColumn('markup_percent');
        });
        Schema::dropIfExists('checkout_pricing');
    }
};
