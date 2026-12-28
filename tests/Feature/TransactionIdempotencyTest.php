<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FinanceTransaction;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\LaundryTransaction;
use App\Models\Machine;
use App\Models\MachineRate;
use App\Models\Service;
use App\Models\TransactionItem;
use App\Models\TransactionMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('provides the authenticated user identity for recovery isolation', function () {
    $staff = User::factory()->create(['role' => 'staff']);
    $this->actingAs($staff)->getJson('/ajax/staff/bootstrap')->assertOk()->assertJsonPath('user.id', $staff->id);
});

function idempotencyStaff(string $email = 'staff1@ssk.test'): User
{
    return User::factory()->create([
        'role' => 'staff',
        'email' => $email,
    ]);
}

function idempotencyFixture(): array
{
    $customer = Customer::create(['name' => 'Walk-in Test', 'contact_number' => '09170000001']);
    $service = Service::create([
        'name' => 'Self Service Wash',
        'base_price' => 0,
        'is_active' => true,
        'requires_washer' => true,
        'requires_dryer' => false,
    ]);
    $washer = Machine::create([
        'name' => 'Washer 1',
        'type' => 'washer',
        'size' => 'giant',
        'status' => 'available',
        'remaining_maintenance_uses' => 12,
        'lifetime_usage_count' => 0,
    ]);
    $rate = MachineRate::query()
        ->where('size', 'giant')
        ->where('kind', 'wash')
        ->first();
    if (! $rate) {
        $rate = MachineRate::create([
            'size' => 'giant',
            'kind' => 'wash',
            'minutes' => MachineRate::WASH_MINUTES,
            'price' => 70,
        ]);
    }
    $ratePrice = (float) $rate->price;
    $category = InventoryCategory::create(['name' => 'Detergents']);
    $item = InventoryItem::create([
        'inventory_category_id' => $category->id,
        'name' => 'Ariel Sachet',
        'unit' => 'sachet',
        'unit_price' => 10,
        'quantity_on_hand' => 10,
        'low_stock_threshold' => 2,
        'status' => 'active',
    ]);

    return compact('customer', 'service', 'washer', 'item', 'ratePrice');
}

function selfServicePayload(array $fixture, array $overrides = []): array
{
    $serviceAmount = $fixture['ratePrice'];

    return array_merge([
        'operation_id' => (string) Str::uuid(),
        'customer_id' => $fixture['customer']->id,
        'transaction_type' => 'self_service',
        'service_id' => $fixture['service']->id,
        'service_amount' => $serviceAmount,
        'machines' => [
            ['machine_id' => $fixture['washer']->id, 'minutes' => MachineRate::WASH_MINUTES],
        ],
        'items' => [
            ['inventory_item_id' => $fixture['item']->id, 'quantity' => 2],
        ],
        'pay_later' => false,
        'cash_tendered' => $serviceAmount + 30,
        'total_amount' => $serviceAmount + 20,
    ], $overrides);
}

it('keeps the freshly installed LPG supply out of customer sales', function () {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();
    $lpg = InventoryItem::query()->where('name', 'LPG 50kg tank')->firstOrFail();
    $lpg->update(['quantity_on_hand' => 2]);

    $bootstrap = $this->actingAs($staff)->getJson('/ajax/staff/bootstrap')->assertOk();
    expect(collect($bootstrap->json('inventory'))->pluck('id')->all())->toContain($lpg->id)
        ->and(collect($bootstrap->json('snacks'))->pluck('id')->all())->not->toContain($lpg->id);

    $payload = selfServicePayload($fixture, [
        'items' => [['inventory_item_id' => $lpg->id, 'quantity' => 1]],
        'total_amount' => $fixture['ratePrice'] + (float) $lpg->unit_price,
        'cash_tendered' => $fixture['ratePrice'] + (float) $lpg->unit_price,
    ]);
    $this->actingAs($staff)->postJson('/ajax/staff/transactions', $payload)->assertStatus(422);
    expect($lpg->fresh()->quantity_on_hand)->toBe(2)
        ->and(LaundryTransaction::count())->toBe(0)
        ->and(FinanceTransaction::count())->toBe(0);
});

it('preserves existing inventory choices when applying the sellability migration', function () {
    $previousConnection = DB::getDefaultConnection();
    config(['database.connections.sellability_migration_test' => [
        'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
    ]]);
    DB::setDefaultConnection('sellability_migration_test');

    try {
        DB::statement('CREATE TABLE inventory_items (id integer PRIMARY KEY, name varchar NOT NULL)');
        DB::table('inventory_items')->insert(['id' => 1, 'name' => 'Existing supply']);
        $migration = require database_path('migrations/2026_12_12_000001_add_is_sellable_to_inventory_items.php');
        $migration->up();
        expect((int) DB::table('inventory_items')->where('id', 1)->value('is_sellable'))->toBe(1);

        DB::table('inventory_items')->where('id', 1)->update(['is_sellable' => false]);
        $migration->up();
        expect((int) DB::table('inventory_items')->where('id', 1)->value('is_sellable'))->toBe(0)
            ->and(DB::table('inventory_items')->where('id', 1)->value('name'))->toBe('Existing supply');
    } finally {
        DB::setDefaultConnection($previousConnection);
        DB::disconnect('sellability_migration_test');
    }
});

it('rejects non-sellable items without sale, stock or income effects and keeps them in operational inventory', function (string $categoryName) {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();
    $category = InventoryCategory::firstOrCreate(['name' => $categoryName]);
    $fixture['item']->update(['inventory_category_id' => $category->id, 'is_sellable' => false]);
    $before = [LaundryTransaction::count(), FinanceTransaction::count(), DB::table('inventory_adjustments')->count()];

    $bootstrap = $this->actingAs($staff)->getJson('/ajax/staff/bootstrap')->assertOk();
    expect(collect($bootstrap->json('inventory'))->pluck('id')->all())->toContain($fixture['item']->id)
        ->and(collect($bootstrap->json('snacks'))->pluck('id')->all())->not->toContain($fixture['item']->id);
    $this->actingAs($staff)->postJson('/ajax/staff/transactions', selfServicePayload($fixture))->assertStatus(422);
    expect([LaundryTransaction::count(), FinanceTransaction::count(), DB::table('inventory_adjustments')->count()])->toBe($before)
        ->and($fixture['item']->fresh()->quantity_on_hand)->toBe(10);

    $payload = selfServicePayload($fixture, ['items' => [], 'detergent_item_id' => $fixture['item']->id, 'detergent_quantity' => 2]);
    $this->actingAs($staff)->postJson('/ajax/staff/transactions', $payload)->assertStatus(422);
    expect([LaundryTransaction::count(), FinanceTransaction::count(), DB::table('inventory_adjustments')->count()])->toBe($before)
        ->and($fixture['item']->fresh()->quantity_on_hand)->toBe(10);

    $this->actingAs($staff)->postJson('/ajax/staff/transactions', selfServicePayload($fixture, ['transaction_type' => 'drop_off']))->assertStatus(422);
    expect([LaundryTransaction::count(), FinanceTransaction::count(), DB::table('inventory_adjustments')->count()])->toBe($before);

    $fixture['item']->update(['name' => 'Customer bag', 'is_sellable' => true]);
    $selection = $this->actingAs($staff)->getJson('/ajax/staff/bootstrap')->assertOk();
    expect(collect($selection->json('snacks'))->pluck('id')->all())->toContain($fixture['item']->id);
    $this->actingAs($staff)->postJson('/ajax/staff/transactions', selfServicePayload($fixture))->assertOk();
    expect($fixture['item']->fresh()->quantity_on_hand)->toBe(8)
        ->and(FinanceTransaction::count())->toBe($before[1] + 1)
        ->and(LaundryTransaction::count())->toBe($before[0] + 1);
})->with(['Supply', 'Supplies']);

it('replays a completed sale after the product is made non-sellable', function () {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();
    $payload = selfServicePayload($fixture);
    $first = $this->actingAs($staff)->postJson('/ajax/staff/transactions', $payload)->assertOk();
    $fixture['item']->update(['is_sellable' => false]);

    $this->actingAs($staff)->postJson('/ajax/staff/transactions', $payload)
        ->assertOk()->assertJsonPath('transaction.id', $first->json('transaction.id'));
    expect($fixture['item']->fresh()->quantity_on_hand)->toBe(8);
});

it('persists operation metadata on initial submission and returns the original transaction on identical replay without duplicating side effects', function () {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();
    $payload = selfServicePayload($fixture);

    $first = $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', $payload)
        ->assertOk();

    $txId = $first->json('transaction.id');
    $tx = LaundryTransaction::findOrFail($txId);

    expect($tx->operation_id)->toBe($payload['operation_id'])
        ->and((int) $tx->operation_actor_id)->toBe($staff->id)
        ->and($tx->operation_fingerprint)->not->toBeNull();

    // Clear cache to prove idempotency does not rely on temporary cache entries.
    Cache::flush();

    $replay = $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', $payload)
        ->assertOk();

    expect($replay->json('transaction.id'))->toBe($txId)
        ->and($replay->json('idempotent_replay'))->toBeTrue()
        ->and(LaundryTransaction::count())->toBe(1)
        ->and(FinanceTransaction::count())->toBe(1)
        ->and(TransactionMachine::count())->toBe(1)
        ->and((int) $fixture['item']->fresh()->quantity_on_hand)->toBe(8)
        ->and(TransactionItem::count())->toBe(1)
        ->and((int) $fixture['washer']->fresh()->lifetime_usage_count)->toBe(1)
        ->and(AuditLog::where('action', 'order.created')->count())->toBe(1);
});

it('rejects a conflicting payload with 409 when reusing the same operation_id', function () {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();
    $opId = (string) Str::uuid();

    $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', selfServicePayload($fixture, ['operation_id' => $opId]))
        ->assertOk();

    $conflicting = selfServicePayload($fixture, [
        'operation_id' => $opId,
        'items' => [['inventory_item_id' => $fixture['item']->id, 'quantity' => 3]],
        'total_amount' => $fixture['ratePrice'] + 30,
        'cash_tendered' => $fixture['ratePrice'] + 30,
    ]);

    $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', $conflicting)
        ->assertStatus(409);

    expect(LaundryTransaction::count())->toBe(1)
        ->and((int) $fixture['item']->fresh()->quantity_on_hand)->toBe(8);
});

it('replays an authorized operation after inventory and service availability change', function () {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();
    $payload = selfServicePayload($fixture);
    $id = $this->actingAs($staff)->postJson('/ajax/staff/transactions', $payload)->assertOk()->json('transaction.id');
    $fixture['item']->update(['status' => 'archived', 'unit_price' => 99]);
    $fixture['service']->update(['is_active' => false, 'requires_washer' => false]);
    $this->actingAs($staff)->postJson('/ajax/staff/transactions', $payload)->assertOk()
        ->assertJsonPath('transaction.id', $id)->assertJsonPath('idempotent_replay', true);
    expect(LaundryTransaction::count())->toBe(1);
});

it('rejects missing or invalid operation_id with 422', function () {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();

    $missing = selfServicePayload($fixture);
    unset($missing['operation_id']);

    $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', $missing)
        ->assertStatus(422)
        ->assertJsonValidationErrors('operation_id');

    $tooShort = selfServicePayload($fixture, ['operation_id' => 'short-123']);
    $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', $tooShort)
        ->assertStatus(422)
        ->assertJsonValidationErrors('operation_id');

    $badChars = selfServicePayload($fixture, ['operation_id' => 'invalid operation id with spaces!']);
    $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', $badChars)
        ->assertStatus(422)
        ->assertJsonValidationErrors('operation_id');
});

it('rejects unauthorized replay by a different staff actor with 403', function () {
    $staffA = idempotencyStaff('staffa@ssk.test');
    $staffB = idempotencyStaff('staffb@ssk.test');
    $fixture = idempotencyFixture();
    $payload = selfServicePayload($fixture);

    $this->actingAs($staffA)
        ->postJson('/ajax/staff/transactions', $payload)
        ->assertOk();

    $this->actingAs($staffB)
        ->postJson('/ajax/staff/transactions', $payload)
        ->assertStatus(403);

    expect(LaundryTransaction::count())->toBe(1);
});

it('does not disclose a transaction if a stored actor number collides with another user', function () {
    $staffA = idempotencyStaff('collisiona@ssk.test');
    $staffB = idempotencyStaff('collisionb@ssk.test');
    $fixture = idempotencyFixture();
    $payload = selfServicePayload($fixture);
    $id = $this->actingAs($staffA)->postJson('/ajax/staff/transactions', $payload)->assertOk()->json('transaction.id');
    LaundryTransaction::whereKey($id)->update(['operation_actor_id' => $staffB->id]);
    $this->actingAs($staffB)->postJson('/ajax/staff/transactions', $payload)->assertStatus(409)->assertJsonMissingPath('transaction');
});

it('allows retry with the same operation_id after a failed transaction rollback', function () {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();
    $opId = (string) Str::uuid();
    $payload = selfServicePayload($fixture, ['operation_id' => $opId]);

    FinanceTransaction::creating(fn () => throw new RuntimeException('Simulated payment failure'));
    try {
        $this->actingAs($staff)
            ->postJson('/ajax/staff/transactions', $payload)
            ->assertStatus(500);
    } finally {
        FinanceTransaction::flushEventListeners();
    }

    expect(LaundryTransaction::count())->toBe(0)
        ->and((int) $fixture['item']->fresh()->quantity_on_hand)->toBe(10);

    $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', $payload)
        ->assertOk();

    expect(LaundryTransaction::count())->toBe(1)
        ->and((int) $fixture['item']->fresh()->quantity_on_hand)->toBe(8);
});

it('allows two legitimate independent submissions with identical transaction details and distinct operation_ids', function () {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();

    $first = $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', selfServicePayload($fixture, ['operation_id' => (string) Str::uuid()]))
        ->assertOk();

    $second = $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', selfServicePayload($fixture, ['operation_id' => (string) Str::uuid()]))
        ->assertOk();

    expect($second->json('transaction.id'))->not->toBe($first->json('transaction.id'))
        ->and(LaundryTransaction::count())->toBe(2)
        ->and(FinanceTransaction::count())->toBe(2)
        ->and((int) $fixture['item']->fresh()->quantity_on_hand)->toBe(6);
});

it('rolls back the entire transaction when the required order.created audit write fails and allows safe retry', function () {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();
    $opId = (string) Str::uuid();
    $payload = selfServicePayload($fixture, ['operation_id' => $opId]);

    AuditLog::creating(fn () => throw new RuntimeException('Simulated audit failure'));
    try {
        $this->actingAs($staff)
            ->postJson('/ajax/staff/transactions', $payload)
            ->assertStatus(500);
    } finally {
        AuditLog::flushEventListeners();
    }

    expect(LaundryTransaction::count())->toBe(0)
        ->and(FinanceTransaction::count())->toBe(0)
        ->and(TransactionMachine::count())->toBe(0)
        ->and((int) $fixture['item']->fresh()->quantity_on_hand)->toBe(10)
        ->and((int) $fixture['washer']->fresh()->lifetime_usage_count)->toBe(0)
        ->and(AuditLog::where('action', 'order.created')->count())->toBe(0);

    $this->actingAs($staff)
        ->postJson('/ajax/staff/transactions', $payload)
        ->assertOk();

    expect(LaundryTransaction::count())->toBe(1)
        ->and(FinanceTransaction::count())->toBe(1)
        ->and(TransactionMachine::count())->toBe(1)
        ->and((int) $fixture['item']->fresh()->quantity_on_hand)->toBe(8)
        ->and((int) $fixture['washer']->fresh()->lifetime_usage_count)->toBe(1)
        ->and(AuditLog::where('action', 'order.created')->count())->toBe(1);
});

it('marks up the combined machine and product subtotal or products alone', function (bool $productsOnly) {
    $staff = idempotencyStaff();
    $fixture = idempotencyFixture();
    DB::table('checkout_pricing')->where('id', 1)->update(['markup_percent' => 12.5]);
    $fixture['item']->update(['unit_price' => 10.02]);
    $payload = selfServicePayload($fixture, $productsOnly ? [
        'transaction_type' => 'drop_off', 'service_id' => null, 'machines' => [], 'service_amount' => 0,
    ] : []);
    $subtotal = round($payload['service_amount'] + 20.04, 2);
    $payload['total_amount'] = $productsOnly ? 22.55 : 95.67;
    $payload['cash_tendered'] = 200;
    $result = $this->actingAs($staff)->postJson('/ajax/staff/transactions', $payload)->assertOk();
    expect((float) $result->json('transaction.total_amount'))->toBe($payload['total_amount'])
        ->and((float) $result->json('transaction.subtotal'))->toBe($subtotal)
        ->and($fixture['item']->fresh()->quantity_on_hand)->toEqual(8);
})->with([true, false]);
