<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('receiving_operations')) {
            $this->assertCompatibleTable();

            return;
        }

        Schema::create('receiving_operations', function (Blueprint $table) {
            $table->string('operation_id', 64)->primary();
            $table->unsignedBigInteger('actor_id');
            $table->string('fingerprint', 64);
            $table->longText('result')->nullable();
            $table->timestamps();
        });
    }

    private function assertCompatibleTable(): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql'], true)) {
            throw new \RuntimeException("Cannot validate receiving_operations on unsupported database driver {$driver}.");
        }

        $columns = collect(Schema::getColumns('receiving_operations'))->keyBy('name');
        $expected = $driver === 'sqlite'
            ? ['operation_id' => 'varchar', 'actor_id' => 'integer', 'fingerprint' => 'varchar', 'result' => 'text', 'created_at' => 'datetime', 'updated_at' => 'datetime']
            : ['operation_id' => 'varchar(64)', 'actor_id' => 'bigint unsigned', 'fingerprint' => 'varchar(64)', 'result' => 'longtext', 'created_at' => 'timestamp', 'updated_at' => 'timestamp'];

        foreach ($expected as $name => $type) {
            $column = $columns->get($name);
            if (! $column) {
                throw new \RuntimeException("Incompatible receiving_operations: required column {$name} is missing; review the table before retrying.");
            }
            $actual = strtolower(trim($column['type']));
            if ($driver === 'sqlite' && in_array($name, ['operation_id', 'fingerprint'], true) && $actual === 'varchar(64)') {
                $actual = 'varchar';
            }
            if ($driver === 'mysql' && $name === 'actor_id') {
                $actual = preg_replace('/^bigint\(\d+\) unsigned$/', 'bigint unsigned', $actual);
            }
            $nullable = in_array($name, ['result', 'created_at', 'updated_at'], true);
            if ($actual !== $type || $column['nullable'] !== $nullable || ! empty($column['generation']) || ! empty($column['auto_increment'])) {
                throw new \RuntimeException("Incompatible receiving_operations.{$name}: expected {$type}, nullable=".($nullable ? 'yes' : 'no')."; review the existing definition before retrying.");
            }
        }

        foreach ($columns as $name => $column) {
            if (! array_key_exists($name, $expected) && ! $column['nullable'] && $column['default'] === null && empty($column['generation']) && empty($column['auto_increment'])) {
                throw new \RuntimeException("Incompatible receiving_operations: extra required column {$name} prevents normal inserts.");
            }
        }

        $indexes = Schema::getIndexes('receiving_operations');
        $primary = array_values(array_filter($indexes, fn ($index) => $index['primary']));
        if (count($primary) !== 1 || $primary[0]['columns'] !== ['operation_id'] || ! $primary[0]['unique']) {
            throw new \RuntimeException('Incompatible receiving_operations: a full primary key on operation_id is required.');
        }
        foreach ($indexes as $index) {
            if ($index['unique'] && ! $index['primary']) {
                throw new \RuntimeException('Incompatible receiving_operations: an additional unique index may reject valid operations.');
            }
        }
        if (Schema::getForeignKeys('receiving_operations') !== []) {
            throw new \RuntimeException('Incompatible receiving_operations: unexpected foreign key constraints require review.');
        }
        if ($driver === 'mysql') {
            $table = DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', ['receiving_operations']);
            if (! $table || strtolower((string) $table->engine) !== 'innodb') {
                throw new \RuntimeException('Incompatible receiving_operations: a transactional InnoDB-compatible table is required.');
            }
            $parts = DB::select("SELECT SUB_PART AS prefix_length FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = 'PRIMARY'", ['receiving_operations']);
            if (count($parts) !== 1 || $parts[0]->prefix_length !== null) {
                throw new \RuntimeException('Incompatible receiving_operations: operation_id primary key must cover the full column.');
            }
            $checks = DB::select("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_TYPE = 'CHECK'", ['receiving_operations']);
            $triggers = DB::select('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = ?', ['receiving_operations']);
            if ($checks !== [] || $triggers !== []) {
                throw new \RuntimeException('Incompatible receiving_operations: unexpected check constraints or triggers require review.');
            }
        } else {
            $table = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", ['receiving_operations']);
            $triggers = DB::select("SELECT name FROM sqlite_master WHERE type = 'trigger' AND tbl_name = ?", ['receiving_operations']);
            if (! $table || preg_match('/\bcheck\s*\(/i', $table->sql) || $triggers !== []) {
                throw new \RuntimeException('Incompatible receiving_operations: unexpected check constraints or triggers require review.');
            }
        }
    }

    public function down(): void
    {
        // Durable operation records must not be deleted by a schema rollback.
    }
};
