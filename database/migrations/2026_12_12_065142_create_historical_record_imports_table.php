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
        Schema::create('historical_record_imports', function (Blueprint $table): void {
            $table->id();
            $table->string('source_manifest_hash', 64)->unique();
            $table->string('source_artifact_hash', 64);
            $table->unsignedSmallInteger('record_count');
            $table->decimal('recorded_total', 10, 2);
            $table->foreignId('imported_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('imported_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('historical_record_imports');
    }
};
