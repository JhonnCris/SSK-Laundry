<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('historical_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('historical_record_import_id')->constrained()->restrictOnDelete();
            $table->string('source_identity', 64)->unique();
            $table->string('operation_id', 64)->unique();
            $table->string('source_fingerprint', 64)->unique();
            $table->date('historical_date')->index();
            $table->string('transaction_type', 32);
            $table->string('service_summary', 255);
            $table->json('service_lines');
            $table->decimal('recorded_total', 10, 2);
            $table->string('customer_reference', 255)->nullable();
            $table->decimal('payment_amount', 10, 2)->nullable();
            $table->decimal('outstanding_amount', 10, 2)->nullable();
            $table->string('lifecycle_status', 64)->nullable();
            $table->string('staff_reference', 255)->nullable();
            $table->string('source_worksheet', 100);
            $table->unsignedInteger('source_row');
            $table->timestamps();
            $table->index(['historical_date', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('historical_records');
    }
};
