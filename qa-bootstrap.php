<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$path = DB::connection()->getDatabaseName();
if (PHP_SAPI !== 'cli' || DB::connection()->getDriverName() !== 'sqlite' || ! in_array(basename($path), ['ssk-isolated-1228.sqlite', ':memory:'], true) || ! getenv('QA_PASSWORD') || DB::connection()->getSchemaBuilder()->hasTable('users')) {
    throw new RuntimeException('Expected an empty disposable QA database.');
}
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('QA migration failed.');
}
$now = now();
$staff = ['name' => 'QA Attendant', 'email' => 'attendant@example.test', 'password' => Hash::make(getenv('QA_PASSWORD')), 'role' => 'staff', 'created_at' => $now, 'updated_at' => $now];
DB::table('users')->insert($staff + ['email_verified_at' => $now]);
DB::table('staff')->insert($staff);
DB::table('users')->insert([
    ...$staff,
    'name' => 'QA Owner',
    'email' => 'owner@example.test',
    'password' => Hash::make(hash('sha256', 'owner:'.getenv('QA_PASSWORD'))),
    'role' => 'admin',
    'email_verified_at' => $now,
]);
foreach (range(1, 30) as $i) {
    DB::table('customers')->insert(['name' => "Sample $i", 'contact_number' => sprintf('0900000%04d', $i), 'created_at' => $now, 'updated_at' => $now]);
}
DB::table('services')->insert(['name' => 'QA Wash', 'base_price' => 200, 'requires_washer' => true, 'requires_dryer' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
DB::table('machines')->insert(['name' => 'QA Washer', 'type' => 'washer', 'size' => 'giant', 'status' => 'available', 'remaining_maintenance_uses' => 500, 'created_at' => $now, 'updated_at' => $now]);
DB::table('inventory_items')->update(['quantity_on_hand' => 100]);
echo "QA ready\n";
