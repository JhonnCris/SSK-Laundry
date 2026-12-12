<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FinanceTransaction;
use App\Models\HistoricalRecord;
use App\Models\HistoricalRecordImport;
use App\Models\InventoryAdjustment;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\LaundryTransaction;
use App\Models\Machine;
use App\Models\Notification;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Support\ApprovedHistoricalRecords;
use Illuminate\Support\Facades\Artisan;

function historicalAdmin(): User
{
    $user = User::factory()->create();
    $user->forceFill(['role' => 'admin'])->save();

    return $user;
}

function importApprovedHistoricalRecords(User $admin): int
{
    return Artisan::call('historical:import-approved-records', [
        '--apply' => true,
        '--actor-user-id' => $admin->id,
        '--manifest-hash' => ApprovedHistoricalRecords::manifestHash(),
        '--source-hash' => ApprovedHistoricalRecords::SOURCE_ARTIFACT_HASH,
    ]);
}

/** @return array<string, mixed> */
function populateOperationalState(): array
{
    $staff = Staff::query()->create(['name' => 'Operational verifier', 'email' => 'operational-verifier@example.test', 'password' => 'password']);
    $customer = Customer::query()->create(['name' => 'Operational customer', 'contact_number' => '09171234567']);
    $machine = Machine::query()->create(['name' => 'Operational Washer', 'type' => 'washer', 'size' => 'large', 'status' => 'available', 'lifetime_usage_count' => 7, 'remaining_maintenance_uses' => 5]);
    $category = InventoryCategory::query()->create(['name' => 'Operational supply']);
    $item = InventoryItem::query()->create(['inventory_category_id' => $category->id, 'name' => 'Operational detergent', 'unit' => 'pack', 'unit_price' => 25, 'quantity_on_hand' => 9, 'low_stock_threshold' => 2, 'status' => 'active', 'is_sellable' => true]);
    $transaction = LaundryTransaction::query()->create(['customer_id' => $customer->id, 'handled_by' => $staff->id, 'transaction_type' => 'self_service', 'status' => 'claimed', 'payment_status' => 'paid', 'subtotal' => 75, 'total_amount' => 75]);
    FinanceTransaction::query()->create(['type' => 'income', 'description' => 'Operational sale', 'amount' => 75, 'staff_id' => $staff->id, 'laundry_transaction_id' => $transaction->id, 'transaction_date' => today()]);
    $item->logMovement(-1, 'Operational sale', $staff->id);
    StaffAttendance::query()->create(['staff_id' => $staff->id, 'clock_in' => now(), 'work_date' => today()]);
    Notification::query()->create(['type' => 'low_stock', 'message' => 'Operational notification', 'notifiable_type' => InventoryItem::class, 'notifiable_id' => $item->id]);

    return operationalSnapshot();
}

/** @return array<string, mixed> */
function operationalSnapshot(): array
{
    return [
        'counts' => [
            'customers' => Customer::query()->count(),
            'staff' => Staff::query()->count(),
            'machines' => Machine::query()->count(),
            'transactions' => LaundryTransaction::query()->count(),
            'finance' => FinanceTransaction::query()->count(),
            'adjustments' => InventoryAdjustment::query()->count(),
            'attendance' => StaffAttendance::query()->count(),
            'notifications' => Notification::query()->count(),
        ],
        'machine_counters' => Machine::query()->orderBy('id')->get(['id', 'lifetime_usage_count', 'remaining_maintenance_uses'])->map->only(['id', 'lifetime_usage_count', 'remaining_maintenance_uses'])->all(),
        'inventory' => InventoryItem::query()->orderBy('id')->get(['id', 'quantity_on_hand', 'status'])->map->only(['id', 'quantity_on_hand', 'status'])->all(),
    ];
}

/** @return array<string, mixed> */
function operationalReportSnapshot(User $admin): array
{
    $report = test()->actingAs($admin)->getJson('/ajax/admin/bootstrap?from='.today()->toDateString().'&to='.today()->toDateString())
        ->assertOk()
        ->json();

    return [
        'total_sales' => $report['metrics']['total_sales'],
        'cash_received' => $report['metrics']['cash_received'],
        'finance_total' => $report['metrics']['finance_total'],
        'orders' => count($report['recent_orders']),
        'finance' => count($report['finance']),
    ];
}

it('dry-runs the restricted historical manifest without database effects', function () {
    expect(Artisan::call('historical:import-approved-records'))->toBe(0)
        ->and(HistoricalRecord::count())->toBe(0)
        ->and(HistoricalRecordImport::count())->toBe(0);
});

it('imports exactly the approved historical records without operational effects', function () {
    $admin = historicalAdmin();
    $operationalState = populateOperationalState();
    $reportBeforeImport = operationalReportSnapshot($admin);

    expect(importApprovedHistoricalRecords($admin))->toBe(0);

    $this->assertDatabaseCount('historical_record_imports', 1);
    $this->assertDatabaseCount('historical_records', 40);
    $this->assertDatabaseHas('historical_record_imports', ['record_count' => 40, 'recorded_total' => 7295, 'imported_by_user_id' => $admin->id]);
    $firstRecord = HistoricalRecord::query()->where('source_identity', 'NOV26-SS-R959')->firstOrFail();

    expect($firstRecord->historical_date->toDateString())->toBe('2026-11-17')
        ->and((float) $firstRecord->recorded_total)->toBe(145.0)
        ->and($firstRecord->customer_reference)->toBeNull()
        ->and($firstRecord->payment_amount)->toBeNull()
        ->and($firstRecord->outstanding_amount)->toBeNull()
        ->and($firstRecord->lifecycle_status)->toBeNull()
        ->and($firstRecord->staff_reference)->toBeNull();

    expect((float) HistoricalRecord::sum('recorded_total'))->toBe(7295.0)
        ->and(HistoricalRecord::whereDate('historical_date', '>=', '2026-11-17')->whereDate('historical_date', '<=', '2026-11-23')->count())->toBe(22)
        ->and(HistoricalRecord::whereDate('historical_date', '>=', '2026-11-24')->whereDate('historical_date', '<=', '2026-11-30')->count())->toBe(18)
        ->and(operationalSnapshot())->toBe($operationalState)
        ->and(operationalReportSnapshot($admin))->toBe($reportBeforeImport)
        ->and(AuditLog::where('action', 'historical_records.imported')->count())->toBe(1);
});

it('replays an identical approved historical import without duplicates', function () {
    $admin = historicalAdmin();

    expect(importApprovedHistoricalRecords($admin))->toBe(0)
        ->and(importApprovedHistoricalRecords($admin))->toBe(0)
        ->and(HistoricalRecordImport::count())->toBe(1)
        ->and(HistoricalRecord::count())->toBe(40)
        ->and(AuditLog::where('action', 'historical_records.imported')->count())->toBe(1);
});

it('rejects a conflicting existing historical manifest', function () {
    $admin = historicalAdmin();
    HistoricalRecordImport::query()->create([
        'source_manifest_hash' => ApprovedHistoricalRecords::manifestHash(),
        'source_artifact_hash' => ApprovedHistoricalRecords::SOURCE_ARTIFACT_HASH,
        'record_count' => 39,
        'recorded_total' => 7200,
        'imported_by_user_id' => $admin->id,
        'imported_at' => now(),
    ]);

    expect(importApprovedHistoricalRecords($admin))->toBe(1)
        ->and(HistoricalRecord::count())->toBe(0);
});

it('rejects a duplicate source identity from another historical batch', function () {
    $admin = historicalAdmin();
    $conflictingImport = HistoricalRecordImport::query()->create([
        'source_manifest_hash' => str_repeat('a', 64),
        'source_artifact_hash' => str_repeat('b', 64),
        'record_count' => 1,
        'recorded_total' => 145,
        'imported_by_user_id' => $admin->id,
        'imported_at' => now(),
    ]);
    $record = ApprovedHistoricalRecords::records()->first();
    HistoricalRecord::query()->create($record + ['historical_record_import_id' => $conflictingImport->id]);

    expect(importApprovedHistoricalRecords($admin))->toBe(1)
        ->and(HistoricalRecordImport::count())->toBe(1)
        ->and(HistoricalRecord::count())->toBe(1)
        ->and(AuditLog::where('action', 'historical_records.imported')->count())->toBe(0);
});

it('rejects an altered manifest hash without database effects', function () {
    $admin = historicalAdmin();

    expect(Artisan::call('historical:import-approved-records', [
        '--apply' => true,
        '--actor-user-id' => $admin->id,
        '--manifest-hash' => str_repeat('0', 64),
        '--source-hash' => ApprovedHistoricalRecords::SOURCE_ARTIFACT_HASH,
    ]))->toBe(1)
        ->and(HistoricalRecordImport::count())->toBe(0)
        ->and(HistoricalRecord::count())->toBe(0);
});

it('rolls back the entire historical batch when its audit event cannot be written', function () {
    $admin = historicalAdmin();
    AuditLog::creating(fn () => throw new RuntimeException('Audit storage unavailable'));

    try {
        expect(importApprovedHistoricalRecords($admin))->toBe(1);
    } finally {
        AuditLog::flushEventListeners();
    }

    expect(HistoricalRecordImport::count())->toBe(0)
        ->and(HistoricalRecord::count())->toBe(0)
        ->and(AuditLog::where('action', 'historical_records.imported')->count())->toBe(0);
});

it('returns only supported historical business data to staff and restricts provenance to administrators', function () {
    $admin = historicalAdmin();
    importApprovedHistoricalRecords($admin);
    $staff = User::factory()->create();
    $staff->forceFill(['role' => 'staff'])->save();

    $this->actingAs($staff)->getJson('/ajax/staff/historical-records?from=2026-11-17&to=2026-11-23')
        ->assertOk()
        ->assertJsonPath('summary.record_count', 22)
        ->assertJsonPath('summary.recorded_total', 3915)
        ->assertJsonPath('pagination.total', 22)
        ->assertJsonMissingPath('records.0.operation_id')
        ->assertJsonMissingPath('records.0.source_fingerprint')
        ->assertJsonMissingPath('records.0.customer_reference');

    $record = HistoricalRecord::firstOrFail();
    $this->actingAs($staff)->getJson('/ajax/admin/historical-records/'.$record->id)->assertForbidden();
    $this->actingAs($admin)->getJson('/ajax/admin/historical-records/'.$record->id)
        ->assertOk()
        ->assertJsonPath('record.source_identity', $record->source_identity)
        ->assertJsonPath('record.customer_reference', null);
});

it('rejects unauthenticated and unapproved users from historical records', function () {
    $this->getJson('/ajax/staff/historical-records')->assertUnauthorized();
    $this->getJson('/ajax/admin/historical-records/1')->assertUnauthorized();

    $pending = User::factory()->create(['role' => 'pending']);
    $this->actingAs($pending)->getJson('/ajax/staff/historical-records')->assertForbidden();
});

it('paginates chronological historical records and applies date filters', function () {
    $admin = historicalAdmin();
    importApprovedHistoricalRecords($admin);
    $staff = User::factory()->create();
    $staff->forceFill(['role' => 'staff'])->save();

    $this->actingAs($staff)->getJson('/ajax/staff/historical-records?page=2')
        ->assertOk()
        ->assertJsonCount(15, 'records')
        ->assertJsonPath('pagination.current_page', 2)
        ->assertJsonPath('pagination.last_page', 3)
        ->assertJsonPath('pagination.total', 40);

    $this->actingAs($staff)->getJson('/ajax/staff/historical-records?from=2026-11-17&to=2026-11-23&page=2')
        ->assertOk()
        ->assertJsonCount(7, 'records')
        ->assertJsonPath('pagination.current_page', 2)
        ->assertJsonPath('pagination.last_page', 2)
        ->assertJsonPath('pagination.total', 22)
        ->assertJsonPath('summary.recorded_total', 3915);
});

it('rejects an invalid historical date range with 422', function () {
    $staff = User::factory()->create();
    $staff->forceFill(['role' => 'staff'])->save();

    $this->actingAs($staff)->getJson('/ajax/staff/historical-records?from=2026-11-24&to=2026-11-17')
        ->assertStatus(422)
        ->assertJsonValidationErrors('to');
});
