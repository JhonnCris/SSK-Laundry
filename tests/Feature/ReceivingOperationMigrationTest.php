<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->previousConnection = DB::getDefaultConnection();
    config(['database.connections.receiving_migration_test' => [
        'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
    ]]);
    DB::setDefaultConnection('receiving_migration_test');
    $this->migrationPath = database_path('migrations/2026_12_11_000001_create_receiving_operations_table.php');
});

afterEach(function () {
    app('migration.repository')->setSource($this->previousConnection);
    app('migrator')->setConnection($this->previousConnection);
    DB::setDefaultConnection($this->previousConnection);
    DB::disconnect('receiving_migration_test');
});

it('creates the receiving schema and enforces unique operation identities', function () {
    (require $this->migrationPath)->up();
    expect(Schema::hasTable('receiving_operations'))->toBeTrue();
    $row = ['operation_id' => 'synthetic-operation-1', 'actor_id' => 1, 'fingerprint' => str_repeat('a', 64), 'result' => '{}'];
    DB::table('receiving_operations')->insert($row);
    expect(fn () => DB::table('receiving_operations')->insert($row))->toThrow(QueryException::class);
    expect(DB::table('receiving_operations')->count())->toBe(1);
});

it('recovers a complete table without changing existing operation records', function () {
    $migration = require $this->migrationPath;
    $migration->up();
    $row = ['operation_id' => 'synthetic-operation-2', 'actor_id' => 7, 'fingerprint' => str_repeat('b', 64), 'result' => '{"restock":123}'];
    DB::table('receiving_operations')->insert($row);
    $before = DB::table('receiving_operations')->first();
    $migration->up();
    expect(DB::table('receiving_operations')->first())->toEqual($before);
    $migration->down();
    expect(DB::table('receiving_operations')->first())->toEqual($before);
});

it('accepts explicitly sized SQLite varchar columns as compatible declarations', function () {
    DB::statement('CREATE TABLE receiving_operations (operation_id varchar(64) NOT NULL PRIMARY KEY, actor_id integer NOT NULL, fingerprint varchar(64) NOT NULL, result text, created_at datetime, updated_at datetime)');
    (require $this->migrationPath)->up();
    expect(Schema::hasTable('receiving_operations'))->toBeTrue();
});

it('rejects incompatible existing receiving definitions without changing data', function (string $definition, string $diagnostic) {
    DB::statement('CREATE TABLE receiving_operations ('.$definition.')');
    $migration = require $this->migrationPath;
    expect(fn () => $migration->up())->toThrow(RuntimeException::class, $diagnostic);
    expect(Schema::hasTable('receiving_operations'))->toBeTrue();
})->with([
    'incorrect identifier length' => ['operation_id varchar(8) NOT NULL PRIMARY KEY, actor_id integer NOT NULL, fingerprint varchar NOT NULL, result text, created_at datetime, updated_at datetime', 'operation_id'],
    'missing fingerprint' => ['operation_id varchar NOT NULL PRIMARY KEY, actor_id integer NOT NULL, result text, created_at datetime, updated_at datetime', 'fingerprint'],
    'nullable actor' => ['operation_id varchar NOT NULL PRIMARY KEY, actor_id integer, fingerprint varchar NOT NULL, result text, created_at datetime, updated_at datetime', 'actor_id'],
    'missing primary key' => ['operation_id varchar NOT NULL, actor_id integer NOT NULL, fingerprint varchar NOT NULL, result text, created_at datetime, updated_at datetime', 'primary key'],
    'composite primary key' => ['operation_id varchar NOT NULL, actor_id integer NOT NULL, fingerprint varchar NOT NULL, result text, created_at datetime, updated_at datetime, PRIMARY KEY (operation_id, actor_id)', 'primary key'],
    'extra required column' => ['operation_id varchar NOT NULL PRIMARY KEY, actor_id integer NOT NULL, fingerprint varchar NOT NULL, result text, created_at datetime, updated_at datetime, extra text NOT NULL', 'extra required'],
    'unexpected check' => ['operation_id varchar NOT NULL PRIMARY KEY, actor_id integer NOT NULL CHECK (actor_id < 0), fingerprint varchar NOT NULL, result text, created_at datetime, updated_at datetime', 'check constraints'],
]);

it('rejects additional unique constraints and preserves existing rows', function () {
    $migration = require $this->migrationPath;
    $migration->up();
    DB::table('receiving_operations')->insert(['operation_id' => 'synthetic-operation-3', 'actor_id' => 2, 'fingerprint' => str_repeat('c', 64)]);
    DB::statement('CREATE UNIQUE INDEX fingerprint_must_be_unique ON receiving_operations (fingerprint)');
    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'additional unique index');
    expect(DB::table('receiving_operations')->where('operation_id', 'synthetic-operation-3')->count())->toBe(1);
});

it('does not record a failed migration as completed', function () {
    DB::statement('CREATE TABLE receiving_operations (operation_id varchar NOT NULL PRIMARY KEY)');
    DB::table('receiving_operations')->insert(['operation_id' => 'existing-record']);
    $repository = app('migration.repository');
    $repository->setSource('receiving_migration_test');
    $repository->createRepository();
    $migrator = app('migrator');
    $migrator->setConnection('receiving_migration_test');
    expect(fn () => $migrator->run([$this->migrationPath]))->toThrow(RuntimeException::class, 'actor_id');
    expect(DB::table('migrations')->count())->toBe(0)
        ->and(DB::table('receiving_operations')->value('operation_id'))->toBe('existing-record');
});
