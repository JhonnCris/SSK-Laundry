<?php

declare(strict_types=1);

/**
 * Reusable Laravel Application Concurrency Harness (Stage 8C).
 *
 * Executes independent PHP processes against a verified disposable MariaDB
 * database, dispatching real HTTP requests through Laravel's HTTP Kernel
 * behind a deterministic file barrier.
 */

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FinanceTransaction;
use App\Models\InventoryItem;
use App\Models\LaundryTransaction;
use App\Models\Machine;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\TransactionMachine;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const BLOCKED_DATABASES = [
    'test_ssk_laba',
    'ssk_laba_dami',
    'ssk_laundry_uat',
    'ssk_laundry_final_validation',
    'mysql',
    'information_schema',
    'performance_schema',
];

function verifyDisposableDatabase(): array
{
    $dbName = getenv('SSK_CONCURRENCY_DB') ?: '';
    $user = getenv('SSK_CONCURRENCY_USER') ?: 'root';
    $password = getenv('SSK_CONCURRENCY_PASSWORD');
    $password = $password === false ? '' : $password;
    $server = getenv('SSK_CONCURRENCY_SERVER_ID') ?: '';
    $approval = getenv('SSK_CONCURRENCY_APPROVAL') ?: '';

    if ($dbName === '' || in_array(strtolower($dbName), BLOCKED_DATABASES, true)) {
        throw new RuntimeException("Refusing to run against missing or protected database: '{$dbName}'.");
    }
    if ($server === '' || $approval === '') {
        throw new RuntimeException('SSK_CONCURRENCY_SERVER_ID and SSK_CONCURRENCY_APPROVAL are required.');
    }

    $pdo = new PDO(
        "mysql:host=127.0.0.1;port=3306;dbname={$dbName};charset=utf8mb4",
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
    );

    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $dbName) {
        throw new RuntimeException('Unexpected selected database.');
    }
    if (! hash_equals($server, (string) $pdo->query('SELECT @@hostname')->fetchColumn())) {
        throw new RuntimeException('Database server hostname does not match SSK_CONCURRENCY_SERVER_ID.');
    }
    $rows = $pdo->query('SELECT approval_hash FROM concurrency_harness_authorization')->fetchAll(PDO::FETCH_COLUMN);
    $expectedHash = hash('sha256', $approval);
    $matched = false;
    foreach ($rows as $rowHash) {
        if (hash_equals((string) $rowHash, $expectedHash)) {
            $matched = true;
            break;
        }
    }
    if (! $matched) {
        throw new RuntimeException('Disposable database authorization marker missing or invalid.');
    }

    return [
        'db' => $dbName,
        'user' => $user,
        'password' => $password,
    ];
}

function bootLaravelApp(array $dbConfig): \Illuminate\Foundation\Application
{
    $envOverrides = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'mysql',
        'DB_URL' => '',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '3306',
        'DB_DATABASE' => $dbConfig['db'],
        'DB_USERNAME' => $dbConfig['user'],
        'DB_PASSWORD' => $dbConfig['password'],
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
    ];
    foreach ($envOverrides as $k => $v) {
        putenv("{$k}={$v}");
        $_ENV[$k] = $v;
        $_SERVER[$k] = $v;
    }

    require_once __DIR__.'/../vendor/autoload.php';
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    if (! $app->environment('testing')
        || config('database.default') !== 'mysql'
        || config('cache.default') !== 'array'
        || config('session.driver') !== 'array'
        || config('queue.default') !== 'sync'
        || DB::selectOne('SELECT DATABASE() AS name')->name !== $dbConfig['db']
        || ! hash_equals((string) getenv('SSK_CONCURRENCY_SERVER_ID'), (string) DB::selectOne('SELECT @@hostname AS name')->name)) {
        throw new RuntimeException('Laravel test configuration or disposable database identity does not match the required isolated settings.');
    }

    return $app;
}

function dispatchAppRequest(\Illuminate\Foundation\Application $app, int $userId, string $method, string $uri, array $payload = []): array
{
    $user = User::findOrFail($userId);
    Auth::login($user);

    $session = $app->make('session.store');
    $session->start();
    $token = $session->token();

    $request = Request::create($uri, $method, $payload, [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        'HTTP_X_CSRF_TOKEN' => $token,
    ]);
    $request->setLaravelSession($session);

    $kernel = $app->make(Kernel::class);
    $started = microtime(true);
    $response = $kernel->handle($request);
    $ended = microtime(true);
    $kernel->terminate($request, $response);

    $decoded = json_decode($response->getContent(), true);

    return [
        'status' => $response->getStatusCode(),
        'body' => is_array($decoded) ? $decoded : ['raw' => substr($response->getContent(), 0, 500)],
        'started' => $started,
        'ended' => $ended,
    ];
}

function createClockedInStaff(string $tag): array
{
    $user = User::create([
        'name' => "Staff {$tag}",
        'email' => "staff.{$tag}@ssk.test",
        'password' => bcrypt('Secret123!'),
        'role' => 'staff',
    ]);
    $staff = Staff::create([
        'user_id' => $user->id,
        'name' => $user->name,
        'email' => $user->email,
        'password' => $user->password,
        'role' => 'staff',
        'is_active' => true,
        'on_duty' => true,
        'last_clock_in_at' => now(),
    ]);
    StaffAttendance::create([
        'staff_id' => $staff->id,
        'work_date' => today(),
        'clock_in' => now(),
    ]);

    return [$user, $staff];
}

function createCustomer(string $tag): Customer
{
    return Customer::create([
        'first_name' => 'Cust',
        'last_name' => $tag,
        'name' => "Cust {$tag}",
        'contact_number' => null,
        'phone_key' => null,
    ]);
}

function createWasherService(string $tag, float $price = 65.0): Service
{
    return Service::forceCreate([
        'name' => "Wash {$tag}",
        'base_price' => $price,
        'rate_per_kg' => 0,
        'requires_washer' => true,
        'requires_dryer' => false,
        'is_active' => true,
    ]);
}

function createWasherMachine(string $tag): Machine
{
    return Machine::create([
        'name' => "Washer {$tag}",
        'type' => 'washer',
        'size' => 'giant',
        'capacity_kg' => 8,
        'status' => 'available',
        'lifetime_usage_count' => 0,
        'remaining_maintenance_uses' => 12,
        'is_active' => true,
    ]);
}

function runWorkerProcess(string $runId, int $scenario, string $worker, array $dbConfig): void
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ssk_app_concurrency_'.$runId;
    $metaPath = $dir.DIRECTORY_SEPARATOR."s{$scenario}_meta.json";
    $meta = json_decode(file_get_contents($metaPath), true, flags: JSON_THROW_ON_ERROR);

    $app = bootLaravelApp($dbConfig);

    $readyFile = $dir.DIRECTORY_SEPARATOR."s{$scenario}_{$worker}.ready";
    file_put_contents($readyFile, 'ready');

    $goFile = $dir.DIRECTORY_SEPARATOR."s{$scenario}.go";
    $deadline = microtime(true) + 20;
    while (! is_file($goFile)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException("Worker {$worker} timed out waiting for go signal.");
        }
        usleep(10000);
    }

    $w = $meta['workers'][$worker];
    if (! empty($w['fail_inventory_movement'])) {
        \App\Models\InventoryAdjustment::creating(fn () => throw new RuntimeException('Synthetic movement failure'));
    }
    $result = dispatchAppRequest($app, (int) $w['user_id'], $w['method'], $w['uri'], $w['payload']);

    file_put_contents(
        $dir.DIRECTORY_SEPARATOR."s{$scenario}_{$worker}.result",
        json_encode($result, JSON_THROW_ON_ERROR)
    );
}

function executeParallelWorkers(string $dir, int $scenario, array $meta): array
{
    file_put_contents($dir.DIRECTORY_SEPARATOR."s{$scenario}_meta.json", json_encode($meta, JSON_THROW_ON_ERROR));

    $runId = basename($dir);
    $runId = substr($runId, strlen('ssk_app_concurrency_'));

    $workers = [];
    foreach (['a', 'b'] as $w) {
        $proc = proc_open(
            [PHP_BINARY, __FILE__, '--worker', $runId, (string) $scenario, $w],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            null,
            ['bypass_shell' => true]
        );
        if (! is_resource($proc)) {
            throw new RuntimeException("Failed to spawn worker {$w}.");
        }
        fclose($pipes[0]);
        $workers[$w] = [$proc, $pipes];
    }

    $deadline = microtime(true) + 20;
    while (! is_file($dir.DIRECTORY_SEPARATOR."s{$scenario}_a.ready") || ! is_file($dir.DIRECTORY_SEPARATOR."s{$scenario}_b.ready")) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException("Workers for scenario {$scenario} did not reach barrier.");
        }
        usleep(10000);
    }

    file_put_contents($dir.DIRECTORY_SEPARATOR."s{$scenario}.go", 'go');

    $errors = [];
    foreach ($workers as $w => [$proc, $pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0) {
            $errors[] = "Worker {$w} exited {$code}: {$stdout} {$stderr}";
        }
    }
    if ($errors !== []) {
        throw new RuntimeException(implode(' | ', $errors));
    }

    $a = json_decode(file_get_contents($dir.DIRECTORY_SEPARATOR."s{$scenario}_a.result"), true, flags: JSON_THROW_ON_ERROR);
    $b = json_decode(file_get_contents($dir.DIRECTORY_SEPARATOR."s{$scenario}_b.result"), true, flags: JSON_THROW_ON_ERROR);

    $overlapped = max($a['started'], $b['started']) < min($a['ended'], $b['ended']);

    return ['a' => $a, 'b' => $b, 'overlapped' => $overlapped];
}

function assertInvariant(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException("Invariant failed: {$message}");
    }
}

/** Exercises real receiving requests on independent PHP processes and database connections. */
function runReceivingScenario(int $scenario, string $tag, string $dir): array
{
    $admin = User::forceCreate([
        'name' => "Receiving {$tag}", 'email' => "receiving.{$tag}@ssk.test",
        'password' => bcrypt('Secret123!'), 'role' => 'admin', 'email_verified_at' => now(),
    ]);
    $other = User::forceCreate([
        'name' => "Receiving other {$tag}", 'email' => "receiving.other.{$tag}@ssk.test",
        'password' => bcrypt('Secret123!'), 'role' => 'admin', 'email_verified_at' => now(),
    ]);
    $category = \App\Models\InventoryCategory::create(['name' => "Receiving {$tag}"]);
    $item = InventoryItem::create([
        'inventory_category_id' => $category->id, 'name' => "Synthetic {$tag}",
        'unit' => 'sachet', 'quantity_on_hand' => 10, 'unit_price' => 15,
        'reorder_level' => 5, 'status' => 'active',
    ]);
    $opA = (string) Str::uuid();
    $opB = $scenario === 17 ? (string) Str::uuid() : $opA;
    $payloadA = ['operation_id' => $opA, 'inventory_item_id' => $item->id, 'quantity_received' => 5, 'confirmed' => true, 'cost' => 25];
    $payloadB = [...$payloadA, 'operation_id' => $opB];
    if ($scenario === 15) {
        $payloadB['quantity_received'] = 7;
    }
    $worker = fn ($user, $payload) => ['user_id' => $user->id, 'method' => 'POST', 'uri' => '/ajax/admin/procurement', 'payload' => $payload];
    $a = $worker($admin, $payloadA);
    $b = $worker($scenario === 16 ? $other : $admin, $payloadB);

    if ($scenario === 18) {
        $failed = executeParallelWorkers($dir, 118, ['workers' => [
            'a' => [...$a, 'fail_inventory_movement' => true],
            'b' => [...$b, 'fail_inventory_movement' => true],
        ]]);
        assertInvariant($failed['a']['status'] === 500 && $failed['b']['status'] === 500, 'Injected movement failures must fail both requests.');
        assertInvariant((int) $item->fresh()->quantity_on_hand === 10, 'Failed requests changed inventory.');
        assertInvariant(DB::table('receiving_operations')->where('operation_id', $opA)->count() === 0, 'Failure left a durable operation.');
        assertInvariant(\App\Models\InventoryRestock::where('inventory_item_id', $item->id)->count() === 0, 'Failure left receiving records.');
        assertInvariant(\App\Models\InventoryAdjustment::where('inventory_item_id', $item->id)->count() === 0, 'Failure left stock movements.');
        assertInvariant(FinanceTransaction::where('description', 'like', '%'.$item->name.'%')->count() === 0, 'Failure left an expense.');
    }

    $res = executeParallelWorkers($dir, $scenario, ['workers' => ['a' => $a, 'b' => $b]]);
    assertInvariant($res['overlapped'], 'Receiving requests did not overlap; repeat the scenario.');
    $statuses = [$res['a']['status'], $res['b']['status']];
    sort($statuses);
    $expected = match ($scenario) {
        15 => [201, 409], 16 => [201, 403], 17 => [201, 201], default => [200, 201],
    };
    sort($expected);
    assertInvariant($statuses === $expected, 'Unexpected response statuses: '.json_encode($statuses));
    $count = $scenario === 17 ? 2 : 1;
    $received = $scenario === 17 ? 10 : ($scenario === 15 && $res['b']['status'] === 201 ? 7 : 5);
    $receipts = \App\Models\InventoryRestock::where('inventory_item_id', $item->id)->get();
    assertInvariant($receipts->count() === $count, 'Incorrect receipt count.');
    assertInvariant((int) $item->fresh()->quantity_on_hand === 10 + $received, 'Incorrect inventory quantity.');
    assertInvariant(\App\Models\InventoryAdjustment::where('inventory_item_id', $item->id)->count() === $count, 'Incorrect stock movement count.');
    assertInvariant((int) \App\Models\InventoryAdjustment::where('inventory_item_id', $item->id)->sum('quantity_change') === $received, 'Incorrect movement quantity.');
    assertInvariant(FinanceTransaction::whereIn('inventory_restock_id', $receipts->pluck('id'))->count() === $count, 'Incorrect expense count.');
    assertInvariant((float) FinanceTransaction::whereIn('inventory_restock_id', $receipts->pluck('id'))->sum('amount') === 25.0 * $count, 'Incorrect expense total.');
    assertInvariant(DB::table('receiving_operations')->whereIn('operation_id', array_unique([$opA, $opB]))->count() === $count, 'Incorrect operation count.');
    $op = DB::table('receiving_operations')->where('operation_id', $opA)->first();
    assertInvariant($op !== null && $op->result !== null && $op->fingerprint !== null, 'Operation result or fingerprint missing.');
    $winner = $res['a']['status'] === 201 ? $res['a'] : $res['b'];
    $winnerId = $res['a']['status'] === 201 ? $a['user_id'] : $b['user_id'];
    assertInvariant((int) $op->actor_id === (int) $winnerId, 'Operation actor does not match the winning request.');

    if ($scenario === 14) {
        // New workers have independently booted applications and empty array caches.
        $replay = executeParallelWorkers($dir, 114, ['workers' => ['a' => $a, 'b' => $a]]);
        assertInvariant($replay['a']['status'] === 200 && $replay['b']['status'] === 200, 'Independent-process replay failed.');
        assertInvariant(($replay['a']['body']['idempotent_replay'] ?? false) === true && ($replay['b']['body']['idempotent_replay'] ?? false) === true, 'Replay response was not identified.');
        assertInvariant(($replay['a']['body']['restock']['id'] ?? null) === ($winner['body']['restock']['id'] ?? null), 'Replay returned a different receipt.');
        assertInvariant((int) $item->fresh()->quantity_on_hand === 15, 'Replay duplicated inventory.');
        assertInvariant(\App\Models\InventoryRestock::where('inventory_item_id', $item->id)->count() === 1, 'Replay duplicated receiving.');
        assertInvariant(\App\Models\InventoryAdjustment::where('inventory_item_id', $item->id)->count() === 1, 'Replay duplicated movements.');
        assertInvariant(FinanceTransaction::whereIn('inventory_restock_id', $receipts->pluck('id'))->count() === 1, 'Replay duplicated expenses.');
    }

    return ['status' => 'PASS', 'overlap' => true, 'detail' => "HTTP {$statuses[0]}/{$statuses[1]}, receipts={$count}, qty=".(int) $item->fresh()->quantity_on_hand];
}

function runScenario(int $scenario, string $runId, string $dir): array
{
    $tag = "{$runId}_s{$scenario}";
    switch ($scenario) {
        case 14:
        case 15:
        case 16:
        case 17:
        case 18:
            return runReceivingScenario($scenario, $tag, $dir);
        case 1:
            // 1. Identical simultaneous transaction submissions using the same operation ID.
            [$user] = createClockedInStaff($tag);
            $customer = createCustomer($tag);
            $service = createWasherService($tag, 65.0);
            $machine = createWasherMachine($tag);
            $opId = (string) Str::uuid();
            $payload = [
                'operation_id' => $opId,
                'customer_id' => $customer->id,
                'transaction_type' => 'self_service',
                'load_weight_kg' => 6,
                'service_id' => $service->id,
                'machines' => [['machine_id' => $machine->id, 'usage_count' => 1]],
                'service_amount' => 65.0,
                'total_amount' => 65.0,
                'payment_status' => 'paid',
                'payment_method' => 'cash',
                'cash_tendered' => 100,
                'products' => [],
            ];
            $res = executeParallelWorkers($dir, 1, [
                'workers' => [
                    'a' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $payload],
                    'b' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $payload],
                ],
            ]);
            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($res['a']['status'] === 200 && $res['b']['status'] === 200, "Expected both 200, got {$res['a']['status']} (".json_encode($res['a']['body']).") and {$res['b']['status']} (".json_encode($res['b']['body']).')');
            $txCount = LaundryTransaction::where('operation_id', $opId)->count();
            $tx = LaundryTransaction::where('operation_id', $opId)->firstOrFail();
            $finCount = FinanceTransaction::where('laundry_transaction_id', $tx->id)->count();
            $usageCount = TransactionMachine::where('laundry_transaction_id', $tx->id)->count();
            $auditCount = AuditLog::where('action', 'order.created')->where('user_id', $user->id)->count();
            $machine->refresh();
            assertInvariant($txCount === 1, "Expected 1 transaction, got {$txCount}");
            assertInvariant($finCount === 1, "Expected 1 finance record, got {$finCount}");
            assertInvariant($usageCount === 1, "Expected 1 machine usage row, got {$usageCount}");
            assertInvariant($auditCount === 1, "Expected 1 order.created audit, got {$auditCount}");
            assertInvariant((int) $machine->lifetime_usage_count === 1, "Expected machine lifetime_usage_count=1, got {$machine->lifetime_usage_count}");

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "HTTP {$res['a']['status']}/{$res['b']['status']}, tx={$txCount}, fin={$finCount}, machine_use={$machine->lifetime_usage_count}, audit={$auditCount}"];

        case 2:
            // 2. Conflicting simultaneous submissions using the same operation ID.
            [$user] = createClockedInStaff($tag);
            $customer = createCustomer($tag);
            $service = createWasherService($tag, 65.0);
            $machine = createWasherMachine($tag);
            $opId = (string) Str::uuid();
            $base = [
                'operation_id' => $opId,
                'customer_id' => $customer->id,
                'transaction_type' => 'self_service',
                'load_weight_kg' => 6,
                'service_id' => $service->id,
                'machines' => [['machine_id' => $machine->id, 'usage_count' => 1]],
                'service_amount' => 65.0,
                'total_amount' => 65.0,
                'payment_status' => 'paid',
                'payment_method' => 'cash',
                'cash_tendered' => 100,
                'products' => [],
            ];
            $conflict = $base;
            $conflict['load_weight_kg'] = 7;

            $res = executeParallelWorkers($dir, 2, [
                'workers' => [
                    'a' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $base],
                    'b' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $conflict],
                ],
            ]);
            $statuses = [$res['a']['status'], $res['b']['status']];
            sort($statuses);
            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($statuses === [200, 409], 'Expected [200, 409], got '.json_encode($statuses).' A='.json_encode($res['a']['body']).' B='.json_encode($res['b']['body']));
            $txCount = LaundryTransaction::where('operation_id', $opId)->count();
            $tx = LaundryTransaction::where('operation_id', $opId)->firstOrFail();
            $finCount = FinanceTransaction::where('laundry_transaction_id', $tx->id)->count();
            assertInvariant($txCount === 1, "Expected 1 transaction, got {$txCount}");
            assertInvariant($finCount === 1, "Expected 1 finance record, got {$finCount}");

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "HTTP {$res['a']['status']}/{$res['b']['status']}, tx={$txCount}, fin={$finCount}"];

        case 3:
            // 3. Independent transactions competing for insufficient inventory.
            [$user] = createClockedInStaff($tag);
            $customer = createCustomer($tag);
            $category = \App\Models\InventoryCategory::firstOrCreate(['name' => 'Detergent']);
            $item = InventoryItem::create([
                'inventory_category_id' => $category->id,
                'name' => "Detergent {$tag}",
                'category' => 'detergent',
                'unit' => 'sachet',
                'quantity_on_hand' => 1,
                'unit_price' => 15.0,
                'reorder_level' => 5,
                'status' => 'active',
            ]);
            $pOnlyService = Service::create([
                'name' => "ProductOnly {$tag}",
                'base_price' => 0,
                'rate_per_kg' => 0,
                'requires_washer' => false,
                'requires_dryer' => false,
                'is_active' => true,
            ]);
            $pA = [
                'operation_id' => (string) Str::uuid(),
                'customer_id' => $customer->id,
                'transaction_type' => 'self_service',
                'service_id' => $pOnlyService->id,
                'service_amount' => 0.0,
                'products_amount' => 15.0,
                'total_amount' => 15.0,
                'payment_status' => 'paid',
                'payment_method' => 'cash',
                'cash_tendered' => 20,
                'detergent_item_id' => $item->id,
                'detergent_quantity' => 1,
            ];
            $pB = $pA;
            $pB['operation_id'] = (string) Str::uuid();

            $res = executeParallelWorkers($dir, 3, [
                'workers' => [
                    'a' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $pA],
                    'b' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $pB],
                ],
            ]);
            $statuses = [$res['a']['status'], $res['b']['status']];
            sort($statuses);
            $item->refresh();
            $movCount = \App\Models\InventoryAdjustment::where('inventory_item_id', $item->id)->count();
            $txCount = LaundryTransaction::whereIn('operation_id', [$pA['operation_id'], $pB['operation_id']])->count();

            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($statuses === [200, 422], 'Expected [200, 422], got '.json_encode($statuses).' A='.json_encode($res['a']['body']).' B='.json_encode($res['b']['body']));
            assertInvariant((int) $item->quantity_on_hand === 0, "Expected quantity_on_hand=0, got {$item->quantity_on_hand}");
            assertInvariant($movCount === 1, "Expected 1 inventory movement, got {$movCount}");
            assertInvariant($txCount === 1, "Expected 1 transaction, got {$txCount}");

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "HTTP {$res['a']['status']}/{$res['b']['status']}, qty={$item->quantity_on_hand}, mov={$movCount}, tx={$txCount}"];

        case 4:
            // 4. Concurrent retrieval payments against the same Drop-Off order.
            [$user, $staff] = createClockedInStaff($tag);
            $customer = createCustomer($tag);
            $order = LaundryTransaction::create([
                'customer_id' => $customer->id,
                'staff_id' => $staff->id,
                'created_by_user_id' => $user->id,
                'service_type' => 'drop_off',
                'status' => 'ready_for_pickup',
                'payment_status' => 'unpaid',
                'total_amount' => 70.0,
                'amount_paid' => 0,
                'washer_required_snapshot' => false,
                'dryer_required_snapshot' => false,
            ]);
            $payload = [
                'status' => 'claimed',
                'payment_method' => 'cash',
                'cash_tendered' => 100,
            ];
            $res = executeParallelWorkers($dir, 4, [
                'workers' => [
                    'a' => ['user_id' => $user->id, 'method' => 'PATCH', 'uri' => "/ajax/staff/transactions/{$order->id}/status", 'payload' => $payload],
                    'b' => ['user_id' => $user->id, 'method' => 'PATCH', 'uri' => "/ajax/staff/transactions/{$order->id}/status", 'payload' => $payload],
                ],
            ]);
            $statuses = [$res['a']['status'], $res['b']['status']];
            sort($statuses);
            $order->refresh();
            $finCount = FinanceTransaction::where('laundry_transaction_id', $order->id)->count();

            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($statuses === [200, 409], 'Expected [200, 409], got '.json_encode($statuses).' A='.json_encode($res['a']['body']).' B='.json_encode($res['b']['body']));
            assertInvariant($order->status === 'claimed' && $order->payment_status === 'paid', "Unexpected order state {$order->status}/{$order->payment_status}");
            assertInvariant($finCount === 1, "Expected 1 finance record, got {$finCount}");

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "HTTP {$res['a']['status']}/{$res['b']['status']}, status={$order->status}, fin={$finCount}"];

        case 5:
            // 5. Different authenticated actors using the same operation ID.
            [$userA] = createClockedInStaff($tag.'_a');
            [$userB] = createClockedInStaff($tag.'_b');
            $customer = createCustomer($tag);
            $service = createWasherService($tag, 65.0);
            $machine = createWasherMachine($tag);
            $opId = (string) Str::uuid();
            $payload = [
                'operation_id' => $opId,
                'customer_id' => $customer->id,
                'transaction_type' => 'self_service',
                'load_weight_kg' => 6,
                'service_id' => $service->id,
                'machines' => [['machine_id' => $machine->id, 'usage_count' => 1]],
                'service_amount' => 65.0,
                'total_amount' => 65.0,
                'payment_status' => 'paid',
                'payment_method' => 'cash',
                'cash_tendered' => 100,
                'products' => [],
            ];
            $res = executeParallelWorkers($dir, 5, [
                'workers' => [
                    'a' => ['user_id' => $userA->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $payload],
                    'b' => ['user_id' => $userB->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $payload],
                ],
            ]);
            $statuses = [$res['a']['status'], $res['b']['status']];
            sort($statuses);
            $txCount = LaundryTransaction::where('operation_id', $opId)->count();
            $tx = LaundryTransaction::where('operation_id', $opId)->firstOrFail();
            $finCount = FinanceTransaction::where('laundry_transaction_id', $tx->id)->count();

            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($statuses === [200, 403], 'Expected [200, 403], got '.json_encode($statuses));
            assertInvariant($txCount === 1, "Expected 1 transaction, got {$txCount}");
            assertInvariant($finCount === 1, "Expected 1 finance record, got {$finCount}");

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "HTTP {$res['a']['status']}/{$res['b']['status']}, tx={$txCount}, actor={$tx->operation_actor_id}"];

        case 6:
            // 6. Failed transaction followed by safe concurrent retry.
            [$user] = createClockedInStaff($tag);
            $customer = createCustomer($tag);
            $category = \App\Models\InventoryCategory::firstOrCreate(['name' => 'Detergent']);
            $item = InventoryItem::create([
                'inventory_category_id' => $category->id,
                'name' => "Detergent {$tag}",
                'category' => 'detergent',
                'unit' => 'sachet',
                'quantity_on_hand' => 0,
                'unit_price' => 15.0,
                'reorder_level' => 5,
                'status' => 'active',
            ]);
            $pOnlyService = Service::create([
                'name' => "ProductOnly {$tag}",
                'base_price' => 0,
                'rate_per_kg' => 0,
                'requires_washer' => false,
                'requires_dryer' => false,
                'is_active' => true,
            ]);
            $opId = (string) Str::uuid();
            $payload = [
                'operation_id' => $opId,
                'customer_id' => $customer->id,
                'transaction_type' => 'self_service',
                'service_id' => $pOnlyService->id,
                'service_amount' => 0.0,
                'products_amount' => 15.0,
                'total_amount' => 15.0,
                'payment_status' => 'paid',
                'payment_method' => 'cash',
                'cash_tendered' => 20,
                'detergent_item_id' => $item->id,
                'detergent_quantity' => 1,
            ];
            $failApp = bootLaravelApp(verifyDisposableDatabase());
            $failRes = dispatchAppRequest($failApp, $user->id, 'POST', '/ajax/staff/transactions', $payload);
            assertInvariant($failRes['status'] === 422, "Expected initial failure 422, got {$failRes['status']}");
            assertInvariant(LaundryTransaction::where('operation_id', $opId)->count() === 0, 'Failed attempt persisted a transaction.');

            $item->update(['quantity_on_hand' => 1]);
            $res = executeParallelWorkers($dir, 6, [
                'workers' => [
                    'a' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $payload],
                    'b' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $payload],
                ],
            ]);
            $txCount = LaundryTransaction::where('operation_id', $opId)->count();
            $tx = LaundryTransaction::where('operation_id', $opId)->firstOrFail();
            $finCount = FinanceTransaction::where('laundry_transaction_id', $tx->id)->count();
            $item->refresh();

            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($res['a']['status'] === 200 && $res['b']['status'] === 200, "Expected both 200 on retry, got {$res['a']['status']}/{$res['b']['status']}");
            assertInvariant($txCount === 1, "Expected 1 transaction, got {$txCount}");
            assertInvariant($finCount === 1, "Expected 1 finance record, got {$finCount}");
            assertInvariant((int) $item->quantity_on_hand === 0, "Expected qty=0, got {$item->quantity_on_hand}");

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "init=422, retry={$res['a']['status']}/{$res['b']['status']}, tx={$txCount}, qty={$item->quantity_on_hand}"];

        case 7:
            // 7. Concurrent Ready transitions.
            [$user, $staff] = createClockedInStaff($tag);
            $customer = createCustomer($tag);
            $order = LaundryTransaction::forceCreate([
                'customer_id' => $customer->id,
                'handled_by' => $staff->id,
                'transaction_type' => 'drop_off',
                'status' => 'processing',
                'payment_status' => 'unpaid',
                'subtotal' => 70.0,
                'total_amount' => 70.0,
                'requires_washer_snapshot' => false,
                'requires_dryer_snapshot' => false,
            ]);
            $res = executeParallelWorkers($dir, 7, [
                'workers' => [
                    'a' => ['user_id' => $user->id, 'method' => 'PATCH', 'uri' => "/ajax/staff/transactions/{$order->id}/status", 'payload' => ['status' => 'ready_for_pickup']],
                    'b' => ['user_id' => $user->id, 'method' => 'PATCH', 'uri' => "/ajax/staff/transactions/{$order->id}/status", 'payload' => ['status' => 'ready_for_pickup']],
                ],
            ]);
            $statuses = [$res['a']['status'], $res['b']['status']];
            sort($statuses);
            $order->refresh();

            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($statuses === [200, 409], 'Expected [200, 409], got '.json_encode($statuses).' A='.json_encode($res['a']['body']).' B='.json_encode($res['b']['body']));
            assertInvariant($order->status === 'ready_for_pickup', "Expected ready_for_pickup, got {$order->status}");

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "HTTP {$res['a']['status']}/{$res['b']['status']}, status={$order->status}"];

        case 8:
            // 8. Concurrent machine-plan recovery.
            [$user, $staff] = createClockedInStaff($tag);
            $customer = createCustomer($tag);
            $machine = createWasherMachine($tag);
            $order = LaundryTransaction::forceCreate([
                'customer_id' => $customer->id,
                'handled_by' => $staff->id,
                'transaction_type' => 'drop_off',
                'status' => 'processing',
                'payment_status' => 'unpaid',
                'subtotal' => 70.0,
                'total_amount' => 70.0,
                'requires_washer_snapshot' => true,
                'requires_dryer_snapshot' => false,
            ]);
            $payload = ['machine_uses' => [['machine_id' => $machine->id, 'uses' => 1]]];
            $res = executeParallelWorkers($dir, 8, [
                'workers' => [
                    'a' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => "/ajax/staff/transactions/{$order->id}/machines", 'payload' => $payload],
                    'b' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => "/ajax/staff/transactions/{$order->id}/machines", 'payload' => $payload],
                ],
            ]);
            $statuses = [$res['a']['status'], $res['b']['status']];
            sort($statuses);
            $machine->refresh();
            $tmCount = TransactionMachine::where('laundry_transaction_id', $order->id)->count();

            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($res['a']['status'] === 200 && $res['b']['status'] === 200, "Expected both 200, got {$res['a']['status']}/{$res['b']['status']}");
            assertInvariant($tmCount === 1, "Expected 1 TransactionMachine, got {$tmCount}");
            assertInvariant((int) $machine->lifetime_usage_count === 0, "Expected machine lifetime_usage_count=0 before Ready, got {$machine->lifetime_usage_count}");

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "HTTP {$res['a']['status']}/{$res['b']['status']}, tm={$tmCount}, planned=1, machine_use={$machine->lifetime_usage_count}"];

        case 9:
            // 9. Ready racing against machine-plan recovery.
            [$user, $staff] = createClockedInStaff($tag);
            $customer = createCustomer($tag);
            $machine = createWasherMachine($tag);
            $order = LaundryTransaction::forceCreate([
                'customer_id' => $customer->id,
                'handled_by' => $staff->id,
                'transaction_type' => 'drop_off',
                'status' => 'processing',
                'payment_status' => 'unpaid',
                'subtotal' => 70.0,
                'total_amount' => 70.0,
                'requires_washer_snapshot' => true,
                'requires_dryer_snapshot' => false,
            ]);
            $res = executeParallelWorkers($dir, 9, [
                'workers' => [
                    'a' => ['user_id' => $user->id, 'method' => 'PATCH', 'uri' => "/ajax/staff/transactions/{$order->id}/status", 'payload' => ['status' => 'ready_for_pickup']],
                    'b' => ['user_id' => $user->id, 'method' => 'POST', 'uri' => "/ajax/staff/transactions/{$order->id}/machines", 'payload' => ['machine_uses' => [['machine_id' => $machine->id, 'uses' => 1]]]],
                ],
            ]);
            $order->refresh();
            $machine->refresh();
            $tmCount = TransactionMachine::where('laundry_transaction_id', $order->id)->count();

            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($res['b']['status'] === 200, "Expected recovery (B) to succeed 200, got {$res['b']['status']}");
            assertInvariant(in_array($res['a']['status'], [200, 422], true), "Expected Ready (A) 200 or 422, got {$res['a']['status']}");
            if ($order->status === 'ready_for_pickup') {
                assertInvariant($tmCount === 1, 'Order reached ready_for_pickup without machine usage!');
                assertInvariant((int) $machine->lifetime_usage_count === 1, "Expected machine lifetime_usage_count=1 after Ready, got {$machine->lifetime_usage_count}");
            } else {
                assertInvariant((int) $machine->lifetime_usage_count === 0, "Expected machine lifetime_usage_count=0 while processing, got {$machine->lifetime_usage_count}");
            }

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "Ready={$res['a']['status']}, Recovery={$res['b']['status']}, order={$order->status}, machine_use={$machine->lifetime_usage_count}"];

        case 10:
            // 10. Concurrent stock receiving.
            $admin = User::forceCreate([
                'name' => "Admin {$tag}",
                'email' => "admin.{$tag}@ssk.test",
                'password' => bcrypt('Secret123!'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]);
            $category = \App\Models\InventoryCategory::firstOrCreate(['name' => 'Detergent']);
            $item = InventoryItem::create([
                'inventory_category_id' => $category->id,
                'name' => "RestockItem {$tag}",
                'category' => 'detergent',
                'unit' => 'sachet',
                'quantity_on_hand' => 10,
                'unit_price' => 15.0,
                'reorder_level' => 5,
                'status' => 'active',
            ]);
            $restock = \App\Models\InventoryRestock::forceCreate([
                'inventory_item_id' => $item->id,
                'quantity_received' => 5,
                'stocked_quantity' => 0,
                'cost' => 50.0,
                'restocked_at' => now(),
            ]);
            $res = executeParallelWorkers($dir, 10, [
                'workers' => [
                    'a' => ['user_id' => $admin->id, 'method' => 'POST', 'uri' => "/ajax/admin/procurement/{$restock->id}/stock", 'payload' => []],
                    'b' => ['user_id' => $admin->id, 'method' => 'POST', 'uri' => "/ajax/admin/procurement/{$restock->id}/stock", 'payload' => []],
                ],
            ]);
            $statuses = [$res['a']['status'], $res['b']['status']];
            sort($statuses);
            $item->refresh();
            $adjCount = \App\Models\InventoryAdjustment::where('inventory_item_id', $item->id)->count();

            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($statuses[0] === 200 && in_array($statuses[1], [409, 422], true), 'Expected [200, 409|422], got '.json_encode($statuses).' A='.json_encode($res['a']['body']).' B='.json_encode($res['b']['body']));
            assertInvariant((int) $item->quantity_on_hand === 15, "Expected quantity_on_hand=15, got {$item->quantity_on_hand}");
            assertInvariant($adjCount === 1, "Expected 1 InventoryAdjustment, got {$adjCount}");

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "HTTP {$res['a']['status']}/{$res['b']['status']}, qty={$item->quantity_on_hand}, adj={$adjCount}"];

        case 11:
            // 11. Service configuration changes during transaction creation.
            [$staffUser] = createClockedInStaff($tag);
            $admin = User::forceCreate([
                'name' => "Admin {$tag}",
                'email' => "admin.{$tag}@ssk.test",
                'password' => bcrypt('Secret123!'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]);
            $customer = createCustomer($tag);
            $service = createWasherService($tag, 65.0);
            $machine = createWasherMachine($tag);
            $opId = (string) Str::uuid();
            $txPayload = [
                'operation_id' => $opId,
                'customer_id' => $customer->id,
                'transaction_type' => 'self_service',
                'load_weight_kg' => 6,
                'service_id' => $service->id,
                'machines' => [['machine_id' => $machine->id, 'usage_count' => 1]],
                'service_amount' => 65.0,
                'total_amount' => 65.0,
                'payment_status' => 'paid',
                'payment_method' => 'cash',
                'cash_tendered' => 100,
                'products' => [],
            ];
            $svcPayload = [
                'name' => $service->name,
                'base_price' => 65.0,
                'rate_per_kg' => 0,
                'requires_washer' => true,
                'requires_dryer' => true,
                'is_active' => true,
            ];
            $res = executeParallelWorkers($dir, 11, [
                'workers' => [
                    'a' => ['user_id' => $staffUser->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $txPayload],
                    'b' => ['user_id' => $admin->id, 'method' => 'PATCH', 'uri' => "/ajax/admin/services/{$service->id}", 'payload' => $svcPayload],
                ],
            ]);
            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($res['b']['status'] === 200, "Expected Admin service update 200, got {$res['b']['status']}");
            assertInvariant(in_array($res['a']['status'], [200, 422], true), "Expected Staff tx 200 or 422, got {$res['a']['status']}");
            $snapDetail = 'rejected_422_due_to_new_dryer_req';
            if ($res['a']['status'] === 200) {
                $tx = LaundryTransaction::where('operation_id', $opId)->firstOrFail();
                assertInvariant($tx->requires_washer_snapshot !== null && $tx->requires_dryer_snapshot !== null, 'Transaction snapshots must not be null.');
                $snapDetail = "snap=({$tx->requires_washer_snapshot},{$tx->requires_dryer_snapshot})";
            }

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "Tx={$res['a']['status']}, Svc={$res['b']['status']}, {$snapDetail}"];

        case 12:
            // 12. Concurrent legacy requirement resolution.
            $admin = User::forceCreate([
                'name' => "Admin {$tag}",
                'email' => "admin.{$tag}@ssk.test",
                'password' => bcrypt('Secret123!'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]);
            [$staffUser, $staff] = createClockedInStaff($tag);
            $customer = createCustomer($tag);
            $order = LaundryTransaction::forceCreate([
                'customer_id' => $customer->id,
                'handled_by' => $staff->id,
                'transaction_type' => 'drop_off',
                'status' => 'processing',
                'payment_status' => 'unpaid',
                'subtotal' => 70.0,
                'total_amount' => 70.0,
                'requires_washer_snapshot' => null,
                'requires_dryer_snapshot' => null,
            ]);
            $payload = [
                'requires_washer' => true,
                'requires_dryer' => false,
                'reason' => 'Legacy concurrency check',
            ];
            $res = executeParallelWorkers($dir, 12, [
                'workers' => [
                    'a' => ['user_id' => $admin->id, 'method' => 'POST', 'uri' => "/ajax/admin/transactions/{$order->id}/resolve-machine-requirements", 'payload' => $payload],
                    'b' => ['user_id' => $admin->id, 'method' => 'POST', 'uri' => "/ajax/admin/transactions/{$order->id}/resolve-machine-requirements", 'payload' => $payload],
                ],
            ]);
            $statuses = [$res['a']['status'], $res['b']['status']];
            sort($statuses);
            $order->refresh();

            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($statuses[0] === 200 && in_array($statuses[1], [409, 422], true), 'Expected [200, 409|422], got '.json_encode($statuses).' A='.json_encode($res['a']['body']).' B='.json_encode($res['b']['body']));
            assertInvariant((bool) $order->requires_washer_snapshot === true && (bool) $order->requires_dryer_snapshot === false, 'Snapshots not persisted.');

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "HTTP {$res['a']['status']}/{$res['b']['status']}, snap=(1,0)"];

        case 13:
            // 13. Concurrent maintenance increments and cleaning.
            [$staffUser] = createClockedInStaff($tag);
            $customer = createCustomer($tag);
            $service = createWasherService($tag, 65.0);
            $washer = Machine::create([
                'name' => "Washer {$tag}",
                'type' => 'washer',
                'size' => 'giant',
                'capacity_kg' => 8,
                'status' => 'available',
                'lifetime_usage_count' => 11,
                'remaining_maintenance_uses' => 1,
                'is_active' => true,
            ]);
            $dryer = Machine::create([
                'name' => "Dryer {$tag}",
                'type' => 'dryer',
                'size' => 'giant',
                'capacity_kg' => 8,
                'status' => 'available',
                'lifetime_usage_count' => 0,
                'remaining_maintenance_uses' => 12,
                'is_active' => true,
            ]);
            $opId = (string) Str::uuid();
            $txPayload = [
                'operation_id' => $opId,
                'customer_id' => $customer->id,
                'transaction_type' => 'self_service',
                'load_weight_kg' => 6,
                'service_id' => $service->id,
                'machines' => [['machine_id' => $washer->id, 'usage_count' => 1]],
                'service_amount' => 65.0,
                'total_amount' => 65.0,
                'payment_status' => 'paid',
                'payment_method' => 'cash',
                'cash_tendered' => 100,
                'products' => [],
            ];
            $res = executeParallelWorkers($dir, 13, [
                'workers' => [
                    'a' => ['user_id' => $staffUser->id, 'method' => 'POST', 'uri' => '/ajax/staff/transactions', 'payload' => $txPayload],
                    'b' => ['user_id' => $staffUser->id, 'method' => 'POST', 'uri' => "/ajax/staff/machines/{$washer->id}/cleanings", 'payload' => []],
                ],
            ]);
            $washer->refresh();
            $dryer->refresh();
            $cleanings = DB::table('machine_cleanings')->where('machine_id', $washer->id)->count();

            assertInvariant($res['overlapped'], 'Workers did not overlap.');
            assertInvariant($res['a']['status'] === 200 && $res['b']['status'] === 200, "Expected both 200, got {$res['a']['status']}/{$res['b']['status']}");
            assertInvariant((int) $washer->lifetime_usage_count === 12, "Expected washer lifetime=12, got {$washer->lifetime_usage_count}");
            assertInvariant((int) $dryer->lifetime_usage_count === 0 && (int) $dryer->remaining_maintenance_uses === 12, 'Dryer counter was affected!');
            assertInvariant($cleanings === 1, "Expected 1 cleaning record, got {$cleanings}");

            return ['status' => 'PASS', 'overlap' => $res['overlapped'], 'detail' => "HTTP {$res['a']['status']}/{$res['b']['status']}, washer_life={$washer->lifetime_usage_count}, dryer_rem={$dryer->remaining_maintenance_uses}, cleanings={$cleanings}"];

        default:
            throw new RuntimeException("Scenario {$scenario} not implemented.");
    }
}

try {
    $dbConfig = verifyDisposableDatabase();

    if (getenv('SSK_CONCURRENCY_CONFIRM_WRITES') !== 'DISPOSABLE_ONLY') {
        throw new RuntimeException('Set SSK_CONCURRENCY_CONFIRM_WRITES=DISPOSABLE_ONLY.');
    }

    if (($argv[1] ?? '') === '--worker') {
        runWorkerProcess($argv[2], (int) $argv[3], $argv[4], $dbConfig);
        exit(0);
    }

    $runArg = '';
    foreach ($argv as $arg) {
        if (str_starts_with($arg, '--run=')) {
            $runArg = substr($arg, 6);
        }
    }
    $scenarios = match ($runArg) {
        'batchA' => [1, 2, 3, 4],
        'batchB' => [5, 6, 7, 8, 9],
        'batchC' => [10, 11, 12, 13],
        'receiving' => [14, 15, 16, 17, 18],
        'all' => range(1, 13),
        default => array_values(array_filter(array_map('intval', explode(',', $runArg)))),
    };
    if ($scenarios === []) {
        throw new RuntimeException('Specify --run=batchA|batchB|batchC|receiving|all|1,2,...');
    }

    bootLaravelApp($dbConfig);

    $runId = bin2hex(random_bytes(6));
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ssk_app_concurrency_'.$runId;
    if (! mkdir($dir, 0700)) {
        throw new RuntimeException("Cannot create barrier directory {$dir}.");
    }

    echo "Run ID: {$runId}\nDatabase: {$dbConfig['db']}\nBarrier dir: {$dir}\n\n";
    $failures = 0;
    foreach ($scenarios as $s) {
        try {
            $out = runScenario($s, $runId, $dir);
            echo sprintf("Scenario %2d: %-4s | overlap=%s | %s\n", $s, $out['status'], $out['overlap'] ? 'YES' : 'NO', $out['detail']);
        } catch (Throwable $e) {
            $failures++;
            echo sprintf("Scenario %2d: FAIL | %s\n", $s, $e->getMessage());
        }
    }

    exit($failures > 0 ? 1 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: '.$e->getMessage()."\n");
    exit(1);
}
