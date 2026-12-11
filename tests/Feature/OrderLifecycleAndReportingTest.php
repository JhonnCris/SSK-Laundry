<?php

use App\Models\Customer;
use App\Models\LaundryTransaction;
use App\Models\Machine;
use App\Models\Service;
use App\Models\Staff;
use App\Models\TransactionMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('uses the locked payment state when releasing an order', function () {
    [$staff] = makeStaffAndAdmin();
    $customer = Customer::create(['name' => 'Payment race test']);
    $order = LaundryTransaction::create(['customer_id' => $customer->id, 'transaction_type' => 'drop_off', 'status' => 'ready_for_pickup', 'payment_status' => 'unpaid', 'subtotal' => 70, 'total_amount' => 70]);
    $intervened = false;
    \Illuminate\Support\Facades\DB::listen(function ($query) use ($order, &$intervened): void {
        if (! $intervened && str_contains(strtolower($query->sql), 'from "laundry_transactions"')) {
            $intervened = true;
            \Illuminate\Support\Facades\DB::table('laundry_transactions')->where('id', $order->id)->update(['payment_status' => 'paid', 'cash_tendered' => 70]);
            \App\Models\FinanceTransaction::create(['type' => 'income', 'description' => 'Earlier payment', 'amount' => 70, 'laundry_transaction_id' => $order->id, 'transaction_date' => today()]);
        }
    });
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$order->id}/status", ['status' => 'claimed', 'cash_tendered' => 70])->assertOk();
    expect($intervened)->toBeTrue()->and($order->fresh()->status)->toBe('claimed')
        ->and(\App\Models\FinanceTransaction::where('laundry_transaction_id', $order->id)->count())->toBe(1);
});

it('rejects a stale status change without creating a misleading audit event', function () {
    [$staff] = makeStaffAndAdmin();
    $customer = Customer::create(['name' => 'Status race test']);
    $order = LaundryTransaction::create(['customer_id' => $customer->id, 'transaction_type' => 'drop_off', 'status' => 'processing', 'payment_status' => 'unpaid', 'subtotal' => 0, 'total_amount' => 0]);
    $order->forceFill(['requires_washer_snapshot' => false, 'requires_dryer_snapshot' => false])->save();
    $intervened = false;
    \Illuminate\Support\Facades\DB::listen(function ($query) use ($order, &$intervened): void {
        if (! $intervened && str_contains(strtolower($query->sql), 'from "laundry_transactions"')) {
            $intervened = true;
            \Illuminate\Support\Facades\DB::table('laundry_transactions')->where('id', $order->id)->update(['status' => 'pending']);
        }
    });
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$order->id}/status", ['status' => 'ready_for_pickup'])->assertStatus(409);
    expect($intervened)->toBeTrue()->and($order->fresh()->status)->toBe('pending');
    $this->assertDatabaseMissing('audit_logs', ['action' => 'order.status_changed']);
});

it('persists all four explicit service machine requirement configurations', function () {
    [, $admin] = makeStaffAndAdmin();
    foreach ([[true, false], [false, true], [true, true], [false, false]] as $index => [$washer, $dryer]) {
        $id = $this->actingAs($admin)->postJson('/ajax/admin/services', ['name' => "Configuration {$index}", 'base_price' => 20, 'is_active' => true, 'requires_washer' => $washer, 'requires_dryer' => $dryer])->assertCreated()->json('service.id');
        $service = Service::findOrFail($id);
        expect($service->requires_washer)->toBe($washer)->and($service->requires_dryer)->toBe($dryer);
    }
});

it('allows only an administrator to resolve an unfinished legacy order once with an audit record', function () {
    [$staff, $admin] = makeStaffAndAdmin();
    $customer = Customer::create(['name' => 'Legacy test']);
    $order = LaundryTransaction::create(['customer_id' => $customer->id, 'transaction_type' => 'drop_off', 'status' => 'processing', 'payment_status' => 'unpaid', 'subtotal' => 0, 'total_amount' => 0]);
    $url = "/ajax/admin/transactions/{$order->id}/resolve-machine-requirements";
    $payload = ['requires_washer' => true, 'requires_dryer' => false, 'reason' => 'Reviewed original order'];
    $this->actingAs($staff)->postJson($url, $payload)->assertForbidden();
    $this->actingAs($admin)->postJson($url, [...$payload, 'reason' => ''])->assertUnprocessable();
    $this->actingAs($admin)->postJson($url, $payload)->assertOk();
    expect($order->fresh()->requires_washer_snapshot)->toBeTrue()->and($order->fresh()->status)->toBe('processing');
    $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'order.machine_requirements_resolved']);
    $this->actingAs($admin)->postJson($url, $payload)->assertUnprocessable();
});

it('rejects completed and partially captured orders and rolls back when auditing fails', function () {
    [, $admin] = makeStaffAndAdmin();
    $customer = Customer::create(['name' => 'Legacy audit test']);
    $order = LaundryTransaction::create(['customer_id' => $customer->id, 'transaction_type' => 'drop_off', 'status' => 'claimed', 'payment_status' => 'paid', 'subtotal' => 0, 'total_amount' => 0]);
    $url = "/ajax/admin/transactions/{$order->id}/resolve-machine-requirements";
    $payload = ['requires_washer' => false, 'requires_dryer' => true, 'reason' => 'Reviewed'];
    $this->actingAs($admin)->postJson($url, $payload)->assertUnprocessable();
    $order->forceFill(['status' => 'processing', 'requires_washer_snapshot' => true])->save();
    $this->actingAs($admin)->postJson($url, $payload)->assertUnprocessable();
    expect($order->fresh()->requires_washer_snapshot)->toBeTrue()->and($order->fresh()->requires_dryer_snapshot)->toBeNull();
    $order->forceFill(['requires_washer_snapshot' => null])->save();
    \App\Models\AuditLog::creating(fn () => throw new RuntimeException('Audit unavailable'));
    $this->actingAs($admin)->postJson($url, $payload)->assertStatus(500);
    expect($order->fresh()->requires_washer_snapshot)->toBeNull()->and($order->fresh()->requires_dryer_snapshot)->toBeNull();
    \App\Models\AuditLog::flushEventListeners();
});

function makeStaffAndAdmin(): array
{
    $staffUser = User::factory()->create(['role' => 'staff', 'email_verified_at' => now()]);
    Staff::create(['user_id' => $staffUser->id, 'name' => 'UAT Staff', 'email' => $staffUser->email, 'password' => $staffUser->password]);
    $adminUser = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);

    return [$staffUser, $adminUser];
}

it('persists drop-off machine selection, counts usage once at ready_for_pickup, and collects payment on retrieval without duplicating sales', function () {
    [$staff, $admin] = makeStaffAndAdmin();
    $this->actingAs($staff)->postJson('/ajax/staff/attendance/clock-in')->assertOk();

    $washer = Machine::create(['name' => 'Washer 1', 'type' => 'washer', 'size' => 'giant', 'status' => 'available']);
    $service = Service::firstOrCreate(['name' => 'Wash Only'], ['base_price' => 70, 'status' => 'active']);
    $service->update(['requires_washer' => true, 'requires_dryer' => false]);
    $customer = Customer::create(['first_name' => 'UAT Unpaid Dropoff', 'last_name' => '']);

    // 1. Create unpaid Drop-Off with initial machine selection (2 uses)
    $res = $this->actingAs($staff)->postJson('/ajax/staff/transactions', [
        'operation_id' => (string) \Illuminate\Support\Str::uuid(),
        'customer_id' => $customer->id,
        'transaction_type' => 'drop_off',
        'service_id' => $service->id,
        'service_amount' => 70,
        'machines' => [['machine_id' => $washer->id, 'uses' => 2]],
        'pay_later' => true,
        'load_weight_kg' => 6.5,
        'total_amount' => 70,
    ])->assertOk();

    $txId = $res->json('transaction.id');
    $service->update(['requires_washer' => false, 'requires_dryer' => true]);
    expect(LaundryTransaction::findOrFail($txId)->requires_washer_snapshot)->toBeTrue()
        ->and(LaundryTransaction::findOrFail($txId)->requires_dryer_snapshot)->toBeFalse();
    expect(TransactionMachine::where('laundry_transaction_id', $txId)->value('planned_usage_count'))->toBe(2);
    expect((int) TransactionMachine::where('laundry_transaction_id', $txId)->value('usage_count'))->toBe(0);

    // 2. Move pending -> processing -> ready_for_pickup without redundant Add machines
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$txId}/status", ['status' => 'processing'])->assertOk();
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$txId}/status", ['status' => 'ready_for_pickup'])->assertOk();

    expect((int) TransactionMachine::where('laundry_transaction_id', $txId)->value('usage_count'))->toBe(2);

    // Repeating ready_for_pickup via undo + ready must not double-count machine usage
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$txId}/status", ['status' => 'processing', 'undo' => true])->assertOk();
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$txId}/status", ['status' => 'ready_for_pickup'])->assertOk();
    expect((int) TransactionMachine::where('laundry_transaction_id', $txId)->value('usage_count'))->toBe(2);

    // 3. Collect payment upon retrieval (claimed) without creating a duplicate sale
    \App\Models\FinanceTransaction::creating(fn () => throw new RuntimeException('Retrieval payment write failed'));
    try {
        $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$txId}/status", ['status' => 'claimed', 'cash_tendered' => 70])->assertStatus(500);
        $failed = LaundryTransaction::findOrFail($txId);
        expect($failed->status)->toBe('ready_for_pickup')->and($failed->payment_status)->toBe('unpaid')
            ->and((float) $failed->total_amount)->toBe(70.0)->and((float) $failed->cash_tendered)->toBe(0.0)
            ->and($failed->requires_washer_snapshot)->toBeTrue()->and($failed->requires_dryer_snapshot)->toBeFalse()
            ->and(LaundryTransaction::count())->toBe(1)
            ->and(\App\Models\FinanceTransaction::where('laundry_transaction_id', $txId)->count())->toBe(0)
            ->and((int) TransactionMachine::where('laundry_transaction_id', $txId)->value('usage_count'))->toBe(2)
            ->and((int) $washer->fresh()->lifetime_usage_count)->toBe(2);
    } finally {
        \App\Models\FinanceTransaction::flushEventListeners();
    }
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$txId}/status", [
        'status' => 'claimed',
        'cash_tendered' => 70,
    ])->assertOk();

    expect(\App\Models\LaundryTransaction::count())->toBe(1);
    expect(\App\Models\LaundryTransaction::find($txId)->payment_status)->toBe('paid');
    expect(LaundryTransaction::findOrFail($txId)->requires_washer_snapshot)->toBeTrue()
        ->and(LaundryTransaction::findOrFail($txId)->requires_dryer_snapshot)->toBeFalse()
        ->and(\App\Models\FinanceTransaction::where('laundry_transaction_id', $txId)->count())->toBe(1);
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$txId}/status", ['status' => 'claimed', 'cash_tendered' => 70])->assertUnprocessable();
    expect((int) $washer->fresh()->lifetime_usage_count)->toBe(2)
        ->and(LaundryTransaction::findOrFail($txId)->requires_washer_snapshot)->toBeTrue()
        ->and(LaundryTransaction::findOrFail($txId)->requires_dryer_snapshot)->toBeFalse();
    $dryer = Machine::create(['name' => 'New requirement dryer', 'type' => 'dryer', 'size' => 'giant', 'status' => 'available']);
    $newOrder = $this->actingAs($staff)->postJson('/ajax/staff/transactions', [
        'operation_id' => (string) \Illuminate\Support\Str::uuid(),
        'customer_id' => $customer->id, 'transaction_type' => 'drop_off', 'service_id' => $service->id,
        'service_amount' => 70, 'machines' => [['machine_id' => $dryer->id, 'uses' => 1]], 'pay_later' => true, 'total_amount' => 70,
    ])->assertOk()->json('transaction.id');
    expect(LaundryTransaction::findOrFail($newOrder)->requires_washer_snapshot)->toBeFalse()
        ->and(LaundryTransaction::findOrFail($newOrder)->requires_dryer_snapshot)->toBeTrue();
});

it('requires a missing machine plan for a wash order and permits recovery', function () {
    [$staff] = makeStaffAndAdmin();
    $this->actingAs($staff)->postJson('/ajax/staff/attendance/clock-in')->assertOk();
    $service = Service::firstOrCreate(['name' => 'Wash Only'], ['base_price' => 70, 'is_active' => true]);
    $service->update(['requires_washer' => true, 'requires_dryer' => false]);
    $customer = Customer::create(['first_name' => 'Example', 'last_name' => '']);
    $washer = Machine::create(['name' => 'Recovery washer', 'type' => 'washer', 'size' => 'giant', 'status' => 'available']);
    $response = $this->actingAs($staff)->postJson('/ajax/staff/transactions', [
        'operation_id' => (string) \Illuminate\Support\Str::uuid(),
        'customer_id' => $customer->id, 'transaction_type' => 'drop_off', 'service_id' => $service->id,
        'service_amount' => 70, 'pay_later' => true, 'total_amount' => 70, 'machines' => [['machine_id' => $washer->id, 'uses' => 1]],
    ])->assertOk();
    $id = $response->json('transaction.id');
    $service->update(['requires_washer' => false, 'requires_dryer' => true]);
    TransactionMachine::where('laundry_transaction_id', $id)->delete();
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$id}/status", ['status' => 'processing'])->assertOk();
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$id}/status", ['status' => 'ready_for_pickup'])->assertUnprocessable()->assertJsonValidationErrors('machine_uses');
    expect((int) $washer->fresh()->lifetime_usage_count)->toBe(0);
    $dryer = Machine::create(['name' => 'Wrong dryer', 'type' => 'dryer', 'size' => 'giant', 'status' => 'available']);
    $this->actingAs($staff)->postJson("/ajax/staff/transactions/{$id}/machines", ['machine_uses' => [['machine_id' => $dryer->id, 'uses' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('machine_uses');
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$id}/status", ['status' => 'ready_for_pickup'])->assertUnprocessable()->assertJsonValidationErrors('machine_uses');
    $this->actingAs($staff)->postJson("/ajax/staff/transactions/{$id}/machines", ['machine_uses' => [['machine_id' => $washer->id, 'uses' => 1]]])->assertOk();
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$id}/status", ['status' => 'ready_for_pickup'])->assertOk();
    expect((int) $washer->fresh()->lifetime_usage_count)->toBe(1)
        ->and(LaundryTransaction::findOrFail($id)->requires_washer_snapshot)->toBeTrue()
        ->and(LaundryTransaction::findOrFail($id)->requires_dryer_snapshot)->toBeFalse();
});

it('allows a non-machine fold service to become ready without a machine plan', function () {
    [$staff] = makeStaffAndAdmin();
    $this->actingAs($staff)->postJson('/ajax/staff/attendance/clock-in')->assertOk();
    $service = Service::create(['name' => 'Fold', 'base_price' => 80, 'is_active' => true, 'requires_washer' => false, 'requires_dryer' => false]);
    $customer = Customer::create(['first_name' => 'Example', 'last_name' => '']);
    $response = $this->actingAs($staff)->postJson('/ajax/staff/transactions', [
        'operation_id' => (string) \Illuminate\Support\Str::uuid(),
        'customer_id' => $customer->id, 'transaction_type' => 'drop_off', 'service_id' => $service->id,
        'service_amount' => 80, 'pay_later' => true, 'total_amount' => 80,
    ])->assertOk();
    $id = $response->json('transaction.id');
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$id}/status", ['status' => 'processing'])->assertOk();
    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$id}/status", ['status' => 'ready_for_pickup'])->assertOk();
});

it('requires explicit service requirements and preserves them across renames', function () {
    [$staff, $admin] = makeStaffAndAdmin();
    $payload = ['name' => 'Pressing', 'base_price' => 20, 'rate_per_kg' => null, 'is_active' => true];
    $this->actingAs($admin)->postJson('/ajax/admin/services', $payload)->assertUnprocessable()->assertJsonValidationErrors(['requires_washer', 'requires_dryer']);
    $response = $this->actingAs($admin)->postJson('/ajax/admin/services', $payload + ['requires_washer' => false, 'requires_dryer' => false])->assertCreated();
    $id = $response->json('service.id');
    $this->actingAs($staff)->patchJson("/ajax/admin/services/{$id}", $payload)->assertForbidden();
    $this->actingAs($admin)->patchJson("/ajax/admin/services/{$id}", ['name' => 'Renamed pressing', 'base_price' => 25, 'rate_per_kg' => null, 'is_active' => true])->assertOk();
    $service = Service::findOrFail($id);
    expect($service->requires_washer)->toBeFalse()->and($service->requires_dryer)->toBeFalse();
});

it('captures configured requirements and rejects an unresolved service', function () {
    [$staff] = makeStaffAndAdmin();
    $this->actingAs($staff)->postJson('/ajax/staff/attendance/clock-in')->assertOk();
    $customer = Customer::create(['first_name' => 'Snapshot example', 'last_name' => '']);
    $service = Service::create(['name' => 'Custom service', 'base_price' => 80, 'is_active' => true]);
    $payload = ['operation_id' => (string) \Illuminate\Support\Str::uuid(), 'customer_id' => $customer->id, 'transaction_type' => 'self_service', 'service_id' => $service->id, 'machines' => [], 'service_amount' => 80, 'total_amount' => 80, 'cash_tendered' => 80, 'requires_washer_snapshot' => true];
    $this->actingAs($staff)->postJson('/ajax/staff/transactions', $payload)->assertUnprocessable()->assertJsonValidationErrors('service_id');
    $service->update(['requires_washer' => false, 'requires_dryer' => false]);
    $response = $this->actingAs($staff)->postJson('/ajax/staff/transactions', $payload)->assertOk();
    $order = \App\Models\LaundryTransaction::findOrFail($response->json('transaction.id'));
    expect($order->requires_washer_snapshot)->toBeFalse()->and($order->requires_dryer_snapshot)->toBeFalse();
    $service->update(['requires_washer' => true, 'name' => 'Renamed']);
    expect($order->fresh()->requires_washer_snapshot)->toBeFalse();
});

it('blocks an unresolved legacy order without changing its snapshot or status', function () {
    [$staff] = makeStaffAndAdmin();
    $customer = Customer::create(['first_name' => 'Legacy example', 'last_name' => '']);
    $order = \App\Models\LaundryTransaction::create(['customer_id' => $customer->id, 'transaction_type' => 'drop_off', 'status' => 'processing', 'payment_status' => 'unpaid', 'subtotal' => 0, 'total_amount' => 0]);

    $this->actingAs($staff)->patchJson("/ajax/staff/transactions/{$order->id}/status", ['status' => 'ready_for_pickup'])->assertUnprocessable()->assertJsonValidationErrors('machine_uses');
    expect($order->fresh()->status)->toBe('processing')->and($order->fresh()->requires_washer_snapshot)->toBeNull()->and($order->fresh()->requires_dryer_snapshot)->toBeNull();
});
