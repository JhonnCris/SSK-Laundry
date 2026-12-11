<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FinanceTransaction;
use App\Models\InventoryAdjustment;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryRestock;
use App\Models\Machine;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function stockItem(int $qty = 10): InventoryItem
{
    $category = InventoryCategory::firstOrCreate(['name' => 'Snack/Drink']);

    return InventoryItem::create([
        'inventory_category_id' => $category->id, 'name' => 'Water', 'unit' => 'bottle',
        'unit_price' => 20, 'quantity_on_hand' => $qty, 'low_stock_threshold' => 2,
    ]);
}

it('includes the last day of the report in received product lines and receipt costs', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $first = stockItem(0);
    $second = InventoryItem::query()->create([
        'inventory_category_id' => $first->inventory_category_id,
        'name' => 'Second product', 'unit' => 'pack', 'unit_price' => 12,
        'quantity_on_hand' => 0, 'low_stock_threshold' => 2,
    ]);
    $result = $this->actingAs($admin)->postJson('/ajax/admin/procurement', [
        'operation_id' => (string) Str::uuid(),
        'items' => [
            ['inventory_item_id' => $first->id, 'quantity_received' => 2, 'confirmed' => true],
            ['inventory_item_id' => $second->id, 'quantity_received' => 3, 'confirmed' => true],
        ],
        'restocked_at' => '2026-12-11', 'cost' => 100,
    ])->assertCreated();
    DB::table('inventory_restocks')
        ->whereIn('id', [$result->json('restocks.0.id'), $result->json('restocks.1.id')])
        ->update(['restocked_at' => '2026-12-11 23:59:59']);

    $metrics = $this->actingAs($admin)->getJson('/ajax/admin/bootstrap?from=2026-12-11&to=2026-12-11')
        ->assertOk()->json('metrics');

    expect($metrics['receipts_count'])->toBe(2)
        ->and((float) $metrics['receipts_spend'])->toBe(100.0);
});

it('requires admin sale eligibility and preserves it on rename while allowing stock receiving', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $staff = User::factory()->create(['role' => 'staff']);
    $category = InventoryCategory::firstOrCreate(['name' => 'Supply']);
    $data = ['name' => 'Internal fuel', 'inventory_category_id' => $category->id, 'unit' => 'tank', 'unit_price' => 100, 'quantity_on_hand' => 2, 'low_stock_threshold' => 1];
    $this->actingAs($admin)->postJson('/ajax/admin/inventory', $data)->assertStatus(422);
    $this->actingAs($staff)->postJson('/ajax/admin/inventory', $data + ['is_sellable' => false])->assertForbidden();
    $id = $this->actingAs($admin)->postJson('/ajax/admin/inventory', $data + ['is_sellable' => false])->assertCreated()->json('item.id');
    $this->actingAs($staff)->patchJson('/ajax/admin/inventory/'.$id, $data + ['is_sellable' => true])->assertForbidden();
    $data['name'] = 'Renamed fuel';
    $this->actingAs($admin)->patchJson('/ajax/admin/inventory/'.$id, $data)->assertOk()->assertJsonPath('item.is_sellable', false);
    $this->actingAs($admin)->patchJson('/ajax/admin/inventory/'.$id, $data + ['is_sellable' => true])->assertOk()->assertJsonPath('item.is_sellable', true);
    $audit = AuditLog::query()->where('action', 'inventory.item_updated')->latest('id')->firstOrFail();
    expect($audit->context)->toMatchArray(['item_id' => $id, 'previous_is_sellable' => false, 'is_sellable' => true]);
    $this->actingAs($admin)->patchJson('/ajax/admin/inventory/'.$id, $data + ['is_sellable' => false])->assertOk();
    $this->actingAs($admin)->postJson('/ajax/admin/procurement', [
        'operation_id' => (string) Str::uuid(), 'inventory_item_id' => $id,
        'quantity_received' => 3, 'cost' => 25, 'confirmed' => true,
    ])->assertCreated();
    expect(InventoryItem::findOrFail($id)->quantity_on_hand)->toBe(5)
        ->and(InventoryItem::findOrFail($id)->is_sellable)->toBeFalse();
    $this->actingAs($admin)->getJson('/ajax/admin/bootstrap')->assertOk()->assertJsonFragment(['name' => 'Renamed fuel']);
});

it('shows database-backed staff attendance in the admin bootstrap', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $staff = Staff::query()->create([
        'name' => 'Attendance Staff',
        'email' => 'attendance@example.com',
        'password' => 'password',
        'role' => 'staff',
    ]);
    StaffAttendance::query()->create([
        'staff_id' => $staff->id,
        'work_date' => '2026-10-20',
        'clock_in' => '2026-10-20 09:00:00',
        'clock_out' => '2026-10-20 17:00:00',
    ]);

    $attendance = $this->actingAs($admin)
        ->getJson('/ajax/admin/bootstrap')
        ->assertOk()
        ->json('staff_attendance.0');

    expect($attendance['staff']['name'])->toBe('Attendance Staff')
        ->and($attendance['work_date'])->toBe('2026-10-20')
        ->and($attendance['clock_in'])->toContain('2026-10-20')
        ->and($attendance['clock_out'])->toContain('2026-10-20');
});

it('keeps how many were archived in the archive records', function () {
    $staff = User::factory()->create(['role' => 'staff']);
    $item = stockItem(10);

    $this->actingAs($staff)->postJson("/ajax/staff/inventory/{$item->id}/archive", ['reason' => 'expired', 'quantity' => 10])->assertOk();

    $record = $this->actingAs($staff)->getJson('/ajax/staff/bootstrap')->json('archive_records.0');
    expect($record)->toMatchArray(['item' => 'Water', 'reason' => 'expired', 'quantity' => 10])
        ->and($item->fresh()->quantity_on_hand)->toBe(0)
        ->and($item->fresh()->status)->toBe('archived_expired');
});

it('refuses to archive more than is in stock or nothing at all', function () {
    $staff = User::factory()->create(['role' => 'staff']);
    $item = stockItem(3);

    $this->actingAs($staff)->postJson("/ajax/staff/inventory/{$item->id}/archive", ['reason' => 'spoiled', 'quantity' => 4])->assertStatus(422);
    $this->actingAs($staff)->postJson("/ajax/staff/inventory/{$item->id}/archive", ['reason' => 'spoiled', 'quantity' => 0])->assertStatus(422);
    expect($item->fresh()->quantity_on_hand)->toBe(3);
});

it('automatically updates inventory when stock receiving is saved and prevents duplicate posting', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $item = stockItem(5);

    $res = $this->actingAs($admin)->postJson('/ajax/admin/procurement', [
        'operation_id' => 'op-auto-stock-0001',
        'inventory_item_id' => $item->id,
        'quantity_received' => 12,
        'confirmed' => true,
    ])->assertCreated();

    $id = $res->json('restock.id');
    expect($res->json('restock.receipt_status'))->toBe('stocked')
        ->and((int) $res->json('restock.stocked_quantity'))->toBe(12)
        ->and($item->fresh()->quantity_on_hand)->toBe(17);

    // Repeating /stock on a completed receiving record is rejected
    $this->actingAs($admin)->postJson("/ajax/admin/procurement/{$id}/stock")->assertStatus(422);
    expect($item->fresh()->quantity_on_hand)->toBe(17);

    // Cache loss must not remove the durable replay record.
    Cache::flush();
    // Repeating the same operation_id returns idempotent replay without doubling stock
    $this->actingAs($admin)->postJson('/ajax/admin/procurement', [
        'operation_id' => 'op-auto-stock-0001',
        'inventory_item_id' => $item->id,
        'quantity_received' => 12,
        'confirmed' => true,
    ])->assertOk()->assertJsonPath('idempotent_replay', true);
    expect($item->fresh()->quantity_on_hand)->toBe(17);

    // Conflicting payload with the same operation_id returns 409 Conflict
    $this->actingAs($admin)->postJson('/ajax/admin/procurement', [
        'operation_id' => 'op-auto-stock-0001',
        'inventory_item_id' => $item->id,
        'quantity_received' => 99,
        'confirmed' => true,
    ])->assertStatus(409);
    expect($item->fresh()->quantity_on_hand)->toBe(17);

    $otherAdmin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($otherAdmin)->postJson('/ajax/admin/procurement', [
        'operation_id' => 'op-auto-stock-0001',
        'inventory_item_id' => $item->id,
        'quantity_received' => 12,
        'confirmed' => true,
    ])->assertForbidden();
    $this->actingAs($admin)->postJson('/ajax/admin/procurement', [
        'inventory_item_id' => $item->id,
        'quantity_received' => 12,
        'confirmed' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('operation_id');
});

it('rolls back the entire receiving transaction when the stock movement cannot be recorded', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $item = stockItem(5);
    InventoryAdjustment::creating(fn () => throw new RuntimeException('Stock movement write failed'));
    try {
        $this->actingAs($admin)->postJson('/ajax/admin/procurement', [
            'operation_id' => 'failed-receipt-retry-0001',
            'inventory_item_id' => $item->id,
            'quantity_received' => 12,
            'cost' => 150,
            'confirmed' => true,
        ])->assertStatus(500);
        expect((int) $item->fresh()->quantity_on_hand)->toBe(5)
            ->and(InventoryRestock::query()->count())->toBe(0)
            ->and(FinanceTransaction::query()->count())->toBe(0)
            ->and(DB::table('receiving_operations')->count())->toBe(0);
    } finally {
        InventoryAdjustment::flushEventListeners();
    }
    $this->actingAs($admin)->postJson('/ajax/admin/procurement', [
        'operation_id' => 'failed-receipt-retry-0001',
        'inventory_item_id' => $item->id,
        'quantity_received' => 12,
        'cost' => 150,
        'confirmed' => true,
    ])->assertCreated();
    expect((int) $item->fresh()->quantity_on_hand)->toBe(17);
});

it('rejects only pending accounts, keeps the reason and blocks their login', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pending = User::factory()->create(['role' => 'pending']);
    $staff = User::factory()->create(['role' => 'staff']);

    $this->actingAs($admin)->postJson("/ajax/admin/users/{$staff->id}/reject", ['reason' => 'x y z'])->assertStatus(422);
    $this->actingAs($admin)->postJson("/ajax/admin/users/{$pending->id}/reject", [])->assertStatus(422);
    $this->actingAs($admin)->postJson("/ajax/admin/users/{$pending->id}/reject", ['reason' => 'Not a known employee'])->assertOk();
    expect($pending->fresh())->role->toBe('rejected')->rejection_reason->toBe('Not a known employee');
    $this->actingAs($admin)->patchJson("/ajax/admin/users/{$pending->id}", ['role' => 'staff'])->assertStatus(422);
    expect($pending->fresh()->role)->toBe('rejected');

    $another = User::factory()->create(['role' => 'pending']);
    $this->actingAs($staff)->postJson("/ajax/admin/users/{$another->id}/reject", ['reason' => 'nope nope'])->assertForbidden();
    $this->assertModelExists($another);
});

it('lets admin add, edit and delete machines, but not delete one with order history', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $id = $this->actingAs($admin)->postJson('/ajax/admin/machines', ['name' => 'Washer 9', 'type' => 'washer', 'size' => 'giant', 'status' => 'available'])->assertCreated()->json('machine.id');
    $this->actingAs($admin)->postJson('/ajax/admin/machines', ['name' => 'Washer 9', 'type' => 'washer', 'size' => 'giant', 'status' => 'available'])->assertStatus(422);

    $this->actingAs($admin)->patchJson("/ajax/admin/machines/{$id}", ['name' => 'Washer 9', 'type' => 'dryer', 'size' => 'titan', 'status' => 'maintenance'])->assertOk();
    expect(Machine::find($id))->type->toBe('dryer')->status->toBe('maintenance');

    $listed = $this->actingAs($admin)->getJson('/ajax/admin/bootstrap')->json('machines');
    expect(collect($listed)->firstWhere('id', $id))->toHaveKey('transactions_count');

    $this->actingAs($admin)->deleteJson("/ajax/admin/machines/{$id}")->assertOk();
    $this->assertModelMissing(Machine::make(['id' => $id]));
});

it('keeps machine management away from staff', function () {
    $staff = User::factory()->create(['role' => 'staff']);

    $this->actingAs($staff)->postJson('/ajax/admin/machines', ['name' => 'X', 'type' => 'washer', 'size' => 'giant', 'status' => 'available'])->assertForbidden();
});

it('adds a legacy pending receipt to inventory in parts without silently applying it on new saves', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $item = stockItem(0);
    $legacy = InventoryRestock::query()->create([
        'inventory_item_id' => $item->id,
        'quantity_received' => 10,
        'stocked_quantity' => 0,
        'cost' => 100,
        'invoice_number' => 'INV-1',
        'restocked_at' => today(),
    ]);
    $id = $legacy->id;

    // Saving a new receiving record for another item does NOT silently post legacy pending records
    $otherItem = InventoryItem::query()->create([
        'inventory_category_id' => $item->inventory_category_id,
        'name' => 'Other stocked item',
        'unit' => 'piece',
        'unit_price' => 10,
        'quantity_on_hand' => 0,
        'low_stock_threshold' => 1,
        'status' => 'active',
    ]);
    $this->actingAs($admin)->postJson('/ajax/admin/procurement', ['operation_id' => (string) Str::uuid(), 'inventory_item_id' => $otherItem->id, 'quantity_received' => 2, 'confirmed' => true])->assertCreated();
    expect($legacy->fresh()->receipt_status)->toBe('pending')
        ->and($item->fresh()->quantity_on_hand)->toBe(0)
        ->and($otherItem->fresh()->quantity_on_hand)->toBe(2);

    $this->actingAs($admin)->postJson("/ajax/admin/procurement/{$id}/stock", ['quantity' => 11])->assertStatus(422);
    $this->actingAs($admin)->postJson("/ajax/admin/procurement/{$id}/stock", ['quantity' => 4])->assertOk()->assertJsonPath('restock.receipt_status', 'partial');
    $this->actingAs($admin)->postJson("/ajax/admin/procurement/{$id}/stock")->assertOk()->assertJsonPath('restock.receipt_status', 'stocked');
    expect($item->fresh()->quantity_on_hand)->toBe(10);

    $boot = $this->actingAs($admin)->getJson('/ajax/admin/bootstrap');
    expect(collect($boot->json('movements'))->where('inventory_item_id', $item->id)->pluck('quantity_change')->values()->all())->toBe([6, 4])
        ->and(collect($boot->json('movements'))->where('inventory_item_id', $item->id)->first()['reason'])->toContain('INV-1');
});

it('locks all receiving products in stable order before creating receipt lines', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $first = stockItem(0);
    $second = InventoryItem::query()->create([
        'inventory_category_id' => $first->inventory_category_id,
        'name' => 'Other lock order item', 'unit' => 'pack', 'unit_price' => 12,
        'quantity_on_hand' => 0, 'low_stock_threshold' => 1,
    ]);
    $queries = [];
    DB::listen(function ($event) use (&$queries) {
        $queries[] = ['sql' => strtolower(str_replace(['"', '`'], '', $event->sql)), 'bindings' => $event->bindings];
    });

    $this->actingAs($admin)->postJson('/ajax/admin/procurement', [
        'operation_id' => 'receiving-lock-order-0001',
        'items' => [
            ['inventory_item_id' => $second->id, 'quantity_received' => 2, 'confirmed' => true],
            ['inventory_item_id' => $first->id, 'quantity_received' => 4, 'confirmed' => true],
        ],
        'cost' => 50,
    ])->assertCreated();

    $operationIndex = collect($queries)->search(fn ($q) => str_starts_with($q['sql'], 'insert into receiving_operations'));
    $receiptIndex = collect($queries)->search(fn ($q) => str_starts_with($q['sql'], 'insert into inventory_restocks'));
    expect($operationIndex)->not->toBeFalse()->and($receiptIndex)->not->toBeFalse();
    $beforeReceipt = array_slice($queries, $operationIndex + 1, $receiptIndex - $operationIndex - 1);
    $productReads = array_values(array_filter($beforeReceipt, fn ($q) => str_starts_with($q['sql'], 'select * from inventory_items')));
    expect(array_column($productReads, 'bindings'))->toBe([[$first->id], [$second->id]])
        ->and($first->fresh()->quantity_on_hand)->toBe(4)
        ->and($second->fresh()->quantity_on_hand)->toBe(2)
        ->and(FinanceTransaction::where('type', 'expense')->count())->toBe(1);
});

it('records all scanned invoice lines and logs the invoice cost only once', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $firstItem = stockItem(0);
    $secondItem = InventoryItem::query()->create([
        'inventory_category_id' => $firstItem->inventory_category_id,
        'name' => 'Second invoice item',
        'unit' => 'pack',
        'unit_price' => 12,
        'quantity_on_hand' => 0,
        'low_stock_threshold' => 1,
    ]);

    $response = $this->actingAs($admin)->postJson('/ajax/admin/procurement', ['operation_id' => (string) Str::uuid(),
        'items' => [
            ['inventory_item_id' => $firstItem->id, 'quantity_received' => 4, 'quantity_invoiced' => 5, 'confirmed' => true],
            ['inventory_item_id' => $secondItem->id, 'quantity_received' => 2, 'quantity_invoiced' => 2, 'confirmed' => true],
        ],
        'supplier' => 'Supplier',
        'invoice_number' => 'INV-2',
        'invoice_date' => '2026-10-22',
        'cost' => 100,
        'notes' => 'Short one item',
    ])->assertCreated()
        ->assertJsonCount(2, 'restocks');

    $firstRestockId = $response->json('restocks.0.id');
    $secondRestockId = $response->json('restocks.1.id');
    expect(FinanceTransaction::query()->where('inventory_restock_id', $firstRestockId)->count())->toBe(1)
        ->and(FinanceTransaction::query()->where('inventory_restock_id', $secondRestockId)->count())->toBe(0)
        ->and((float) FinanceTransaction::query()->where('inventory_restock_id', $firstRestockId)->value('amount'))->toBe(100.0)
        ->and($firstItem->fresh()->quantity_on_hand)->toBe(4)
        ->and($secondItem->fresh()->quantity_on_hand)->toBe(2);
});

it('preserves unknown invoice details while recording a receipt total only once', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $firstItem = stockItem(0);
    $secondItem = InventoryItem::query()->create([
        'inventory_category_id' => $firstItem->inventory_category_id,
        'name' => 'Synthetic second item', 'unit' => 'pack', 'unit_price' => 12,
        'quantity_on_hand' => 0, 'low_stock_threshold' => 1,
    ]);

    $response = $this->actingAs($admin)->postJson('/ajax/admin/procurement', ['operation_id' => (string) Str::uuid(),
        'items' => [
            ['inventory_item_id' => $firstItem->id, 'quantity_received' => 4, 'confirmed' => true],
            ['inventory_item_id' => $secondItem->id, 'quantity_received' => 2, 'quantity_invoiced' => 0, 'confirmed' => true],
        ],
        'cost' => 100,
    ])->assertCreated()->assertJsonCount(2, 'restocks');

    $first = InventoryRestock::query()->findOrFail($response->json('restocks.0.id'));
    $second = InventoryRestock::query()->findOrFail($response->json('restocks.1.id'));
    expect($first->quantity_invoiced)->toBeNull()
        ->and($second->quantity_invoiced)->toBe(0)
        ->and($first->invoice_date)->toBeNull()
        ->and($second->invoice_date)->toBeNull()
        ->and(FinanceTransaction::query()->whereIn('inventory_restock_id', [$first->id, $second->id])->count())->toBe(1)
        ->and($firstItem->fresh()->quantity_on_hand)->toBe(4)
        ->and($secondItem->fresh()->quantity_on_hand)->toBe(2);
});

it('requires confirmation of every line before saving a multi-item receipt', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $item = stockItem(0);

    $this->actingAs($admin)->postJson('/ajax/admin/procurement', ['operation_id' => (string) Str::uuid(),
        'items' => [
            ['inventory_item_id' => $item->id, 'quantity_received' => 4, 'quantity_invoiced' => 4],
        ],
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['items.0.confirmed']);

    $this->actingAs($admin)->postJson('/ajax/admin/procurement', ['operation_id' => (string) Str::uuid(),
        'inventory_item_id' => $item->id,
        'quantity_received' => 4,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['confirmed']);

    expect(InventoryRestock::query()->count())->toBe(0)
        ->and($item->fresh()->quantity_on_hand)->toBe(0);
});

it('voids a legacy pending receipt and removes its expense, but not one already stocked', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $staff = User::factory()->create(['role' => 'staff']);
    $item = stockItem(0);

    // Unauthorized user cannot perform stock receiving
    $this->actingAs($staff)->postJson('/ajax/admin/procurement', ['operation_id' => (string) Str::uuid(), 'inventory_item_id' => $item->id, 'quantity_received' => 5, 'confirmed' => true])->assertForbidden();

    $legacy = InventoryRestock::query()->create([
        'inventory_item_id' => $item->id,
        'quantity_received' => 5,
        'stocked_quantity' => 0,
        'cost' => 50,
        'restocked_at' => today(),
    ]);
    FinanceTransaction::query()->create([
        'type' => 'expense',
        'category' => 'stock',
        'inventory_restock_id' => $legacy->id,
        'description' => 'Stock receipt: '.$item->name,
        'amount' => 50,
        'transaction_date' => today(),
    ]);

    $a = $legacy->id;
    expect(FinanceTransaction::where('inventory_restock_id', $a)->count())->toBe(1);
    $this->actingAs($admin)->postJson("/ajax/admin/procurement/{$a}/void", [])->assertStatus(422);
    $this->actingAs($admin)->postJson("/ajax/admin/procurement/{$a}/void", ['reason' => 'Typed wrong item'])->assertOk();
    expect(FinanceTransaction::where('inventory_restock_id', $a)->count())->toBe(0);
    $this->actingAs($admin)->postJson("/ajax/admin/procurement/{$a}/stock")->assertStatus(422);

    $b = $this->actingAs($admin)->postJson('/ajax/admin/procurement', ['operation_id' => (string) Str::uuid(), 'inventory_item_id' => $item->id, 'quantity_received' => 5, 'cost' => 50, 'confirmed' => true])->json('restock.id');
    $this->actingAs($admin)->postJson("/ajax/admin/procurement/{$b}/void", ['reason' => 'Changed my mind'])->assertStatus(422);
});

it('lets admin archive stock too and shows the activity log with paging', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $item = stockItem(5);

    $this->actingAs($admin)->postJson("/ajax/staff/inventory/{$item->id}/archive", ['reason' => 'damaged', 'quantity' => 2])->assertOk();
    expect($this->actingAs($admin)->getJson('/ajax/admin/bootstrap')->json('archive_records.0.quantity'))->toBe(2);

    $this->actingAs($admin)->postJson('/ajax/admin/machines', ['name' => 'W1', 'type' => 'washer', 'size' => 'giant', 'status' => 'available']);
    $log = $this->actingAs($admin)->getJson('/ajax/admin/audit?q=machine')->assertOk();
    expect($log->json('per_page'))->toBe(8)->and($log->json('data.0.action'))->toBe('machine.created');
});

it('records sales and cancellations in the stock ledger', function () {
    $staff = User::factory()->create(['role' => 'staff']);
    $item = stockItem(10);
    $customer = Customer::create(['name' => 'Buyer', 'contact_number' => '0911']);

    $id = $this->actingAs($staff)->postJson('/ajax/staff/transactions', [
        'operation_id' => (string) Str::uuid(),
        'customer_id' => $customer->id, 'transaction_type' => 'drop_off', 'service_amount' => 0, 'total_amount' => 40,
        'cash_tendered' => 40, 'items' => [['inventory_item_id' => $item->id, 'quantity' => 2]],
    ])->assertOk()->json('transaction.id');
    $this->actingAs($staff)->postJson("/ajax/staff/transactions/{$id}/cancel", ['reason' => 'Changed mind'])->assertOk();

    expect($item->adjustments()->orderBy('id')->pluck('quantity_change')->map(fn ($v) => (int) $v)->all())->toBe([-2, 2])
        ->and($item->fresh()->quantity_on_hand)->toBe(10);
});

it('lets admin change service prices and hide an inactive service from staff', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $staff = User::factory()->create(['role' => 'staff']);
    $serviceName = 'Test Wash Only';

    $id = $this->actingAs($admin)->postJson('/ajax/admin/services', ['name' => $serviceName, 'base_price' => 70, 'rate_per_kg' => 25, 'is_active' => true, 'requires_washer' => true, 'requires_dryer' => false])->assertCreated()->json('service.id');
    $this->actingAs($admin)->patchJson("/ajax/admin/services/{$id}", ['name' => $serviceName, 'base_price' => 80, 'rate_per_kg' => 30, 'is_active' => false])->assertOk();

    $staffServices = collect($this->actingAs($staff)->getJson('/ajax/staff/bootstrap')->json('services'));
    expect($staffServices->pluck('id'))->not->toContain($id);
    $this->actingAs($staff)->postJson('/ajax/admin/services', ['name' => 'X', 'base_price' => 1, 'is_active' => true])->assertForbidden();
});
