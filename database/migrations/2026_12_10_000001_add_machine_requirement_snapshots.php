<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->assertCompatibleExistingColumn('services', 'requires_washer');
        $this->assertCompatibleExistingColumn('services', 'requires_dryer');
        $this->assertCompatibleExistingColumn('laundry_transactions', 'requires_washer_snapshot');
        $this->assertCompatibleExistingColumn('laundry_transactions', 'requires_dryer_snapshot');

        if (! Schema::hasColumn('services', 'requires_washer') || ! Schema::hasColumn('services', 'requires_dryer')) {
            Schema::table('services', function (Blueprint $table): void {
                if (! Schema::hasColumn('services', 'requires_washer')) {
                    $table->boolean('requires_washer')->nullable();
                }
                if (! Schema::hasColumn('services', 'requires_dryer')) {
                    $table->boolean('requires_dryer')->nullable();
                }
            });
        }

        if (! Schema::hasColumn('laundry_transactions', 'requires_washer_snapshot') || ! Schema::hasColumn('laundry_transactions', 'requires_dryer_snapshot')) {
            Schema::table('laundry_transactions', function (Blueprint $table): void {
                if (! Schema::hasColumn('laundry_transactions', 'requires_washer_snapshot')) {
                    $table->boolean('requires_washer_snapshot')->nullable();
                }
                if (! Schema::hasColumn('laundry_transactions', 'requires_dryer_snapshot')) {
                    $table->boolean('requires_dryer_snapshot')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Requirement snapshots may contain operational evidence; preserve them.
    }

    private function assertCompatibleExistingColumn(string $table, string $column): void
    {
        if (! Schema::hasColumn($table, $column) || DB::getDriverName() === 'sqlite') {
            return;
        }

        $info = DB::selectOne(
            'SELECT DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        if ($info && ($info->IS_NULLABLE !== 'YES' || ! in_array(strtolower((string) $info->DATA_TYPE), ['tinyint', 'bool', 'boolean', 'smallint', 'int', 'integer'], true))) {
            throw new \RuntimeException("Incompatible existing column definition for {$table}.{$column} ({$info->DATA_TYPE}, nullable={$info->IS_NULLABLE}).");
        }
    }
};
