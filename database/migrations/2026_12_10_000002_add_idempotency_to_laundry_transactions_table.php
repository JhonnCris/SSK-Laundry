<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laundry_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('laundry_transactions', 'operation_id')) {
                $table->string('operation_id', 64)->nullable()->after('id');
            }
            if (! Schema::hasColumn('laundry_transactions', 'operation_actor_id')) {
                $table->unsignedBigInteger('operation_actor_id')->nullable()->after('operation_id');
            }
            if (! Schema::hasColumn('laundry_transactions', 'operation_fingerprint')) {
                $table->string('operation_fingerprint', 64)->nullable()->after('operation_actor_id');
            }
            $table->unique('operation_id', 'laundry_transactions_operation_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('laundry_transactions', function (Blueprint $table) {
            $table->dropUnique('laundry_transactions_operation_id_unique');
            $table->dropColumn(['operation_id', 'operation_actor_id', 'operation_fingerprint']);
        });
    }
};
