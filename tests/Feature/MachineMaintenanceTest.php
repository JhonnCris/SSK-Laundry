<?php

use App\Models\Customer;
use App\Models\LaundryTransaction;
use App\Models\Machine;
use App\Models\MachineCleaning;
use App\Models\Staff;
use App\Models\TransactionMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('counts each committed self-service machine once and never below zero', function () {
    $user = User::factory()->create(['role' => 'staff']);
    Staff::create(['name' => $user->name, 'email' => $user->email, 'password' => $user->password]);
    $staff = Staff::where('email', $user->email)->firstOrFail();
    DB::table('staff_attendance')->insert(['staff_id' => $staff->id, 'clock_in' => now(), 'work_date' => today(), 'created_at' => now(), 'updated_at' => now()]);
    $customer = Customer::create(['name' => 'Maintenance Test', 'contact_number' => '09000000001']);
    $washer = Machine::create(['name' => 'Washer Test', 'type' => 'washer', 'size' => 'giant', 'status' => 'available', 'remaining_maintenance_uses' => 1]);
    $dryer = Machine::create(['name' => 'Dryer Test', 'type' => 'dryer', 'size' => 'giant', 'status' => 'available', 'remaining_maintenance_uses' => 1]);

    $this->actingAs($user)->postJson('/ajax/staff/transactions', ['customer_id' => $customer->id, 'transaction_type' => 'self_service', 'machines' => [['machine_id' => $washer->id], ['machine_id' => $dryer->id, 'minutes' => 20]], 'service_amount' => 115, 'total_amount' => 115, 'cash_tendered' => 115])->assertOk();

    expect($washer->fresh()->lifetime_usage_count)->toBe(1)->and($washer->fresh()->remaining_maintenance_uses)->toBe(0)
        ->and($dryer->fresh()->lifetime_usage_count)->toBe(1)->and($dryer->fresh()->remaining_maintenance_uses)->toBe(0);
});

it('records early cleaning without altering lifetime use', function () {
    $user = User::factory()->create(['role' => 'staff']);
    $staff = Staff::create(['name' => $user->name, 'email' => $user->email, 'password' => $user->password]);
    DB::table('staff_attendance')->insert(['staff_id' => $staff->id, 'clock_in' => now(), 'work_date' => today(), 'created_at' => now(), 'updated_at' => now()]);
    $machine = Machine::create(['name' => 'Dryer Clean', 'type' => 'dryer', 'size' => 'giant', 'status' => 'available', 'lifetime_usage_count' => 9, 'remaining_maintenance_uses' => 3]);

    $this->actingAs($user)->postJson("/ajax/staff/machines/{$machine->id}/cleanings")->assertOk();

    expect($machine->fresh()->lifetime_usage_count)->toBe(9)->and($machine->fresh()->remaining_maintenance_uses)->toBe(12)
        ->and(MachineCleaning::where('machine_id', $machine->id)->value('remaining_uses_before'))->toBe(3);
});

it('includes cleaning-due machines in the admin attention data', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $machine = Machine::create(['name' => 'Admin Due Dryer', 'type' => 'dryer', 'size' => 'titan', 'status' => 'available', 'remaining_maintenance_uses' => 0]);

    $this->actingAs($admin)->getJson('/ajax/admin/bootstrap')
        ->assertOk()
        ->assertJsonPath('metrics.machines_attention', 1)
        ->assertJsonPath('machines_attention.0.id', $machine->id);
});

it('records explicit repeated drop-off uses once per submission token', function () {
    $user = User::factory()->create(['role' => 'staff']);
    $staff = Staff::create(['name' => $user->name, 'email' => $user->email, 'password' => $user->password]);
    DB::table('staff_attendance')->insert(['staff_id' => $staff->id, 'clock_in' => now(), 'work_date' => today(), 'created_at' => now(), 'updated_at' => now()]);
    $customer = Customer::create(['name' => 'Drop-off Maintenance', 'contact_number' => '09000000003']);
    $transaction = LaundryTransaction::create([
        'customer_id' => $customer->id,
        'handled_by' => $staff->id,
        'transaction_type' => 'drop_off',
        'status' => 'processing',
        'payment_status' => 'unpaid',
        'subtotal' => 0,
        'total_amount' => 0,
    ]);
    $machine = Machine::create(['name' => 'Repeated Washer', 'type' => 'washer', 'size' => 'giant', 'status' => 'available']);
    $endpoint = "/ajax/staff/transactions/{$transaction->id}/machines";

    $this->actingAs($user)->postJson($endpoint, [
        'machine_uses' => [['machine_id' => $machine->id, 'uses' => 2]],
        'client_token' => 'drop-off-first-use-token',
    ])->assertOk();

    expect($machine->fresh()->lifetime_usage_count)->toBe(2)
        ->and($machine->fresh()->remaining_maintenance_uses)->toBe(10)
        ->and(TransactionMachine::where('laundry_transaction_id', $transaction->id)->value('usage_count'))->toBe(2);

    $this->actingAs($user)->postJson($endpoint, [
        'machine_uses' => [['machine_id' => $machine->id, 'uses' => 2]],
        'client_token' => 'drop-off-first-use-token',
    ])->assertStatus(409);

    $this->actingAs($user)->postJson($endpoint, [
        'machine_uses' => [['machine_id' => $machine->id, 'uses' => 1]],
        'client_token' => 'drop-off-second-use-token',
    ])->assertOk();

    expect($machine->fresh()->lifetime_usage_count)->toBe(3)
        ->and($machine->fresh()->remaining_maintenance_uses)->toBe(9)
        ->and(TransactionMachine::where('laundry_transaction_id', $transaction->id)->value('usage_count'))->toBe(3);
});
