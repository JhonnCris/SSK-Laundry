<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->unsignedInteger('lifetime_usage_count')->default(0)->after('status');
            $table->unsignedTinyInteger('remaining_maintenance_uses')->default(12)->after('lifetime_usage_count');
        });

        Schema::table('transaction_machines', function (Blueprint $table) {
            $table->unsignedSmallInteger('usage_count')->default(1)->after('price');
        });

        // Reconcile historical, recorded machine selections without claiming an
        // unknown prior cleaning state. The new 12-use cycle starts at this baseline.
        DB::table('machines')->orderBy('id')->each(function (object $machine): void {
            $count = DB::table('transaction_machines')->where('machine_id', $machine->id)->sum('usage_count');
            DB::table('machines')->where('id', $machine->id)->update(['lifetime_usage_count' => $count]);
        });

        Schema::create('machine_cleanings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('remaining_uses_before');
            $table->timestamp('cleaned_at');
            $table->timestamps();
        });

        Schema::create('machine_usage_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laundry_transaction_id')->constrained()->cascadeOnDelete();
            $table->string('client_token', 64)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_usage_submissions');
        Schema::dropIfExists('machine_cleanings');
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn(['lifetime_usage_count', 'remaining_maintenance_uses']);
        });
        Schema::table('transaction_machines', function (Blueprint $table) {
            $table->dropColumn('usage_count');
        });
    }
};
