<?php

use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function pricingPayload(array $overrides = []): array
{
    $customer = Customer::create(['name' => 'Test Customer', 'contact_number' => '0900']);
    $service = Service::create(['name' => 'Wash', 'base_price' => 100, 'is_active' => true, 'requires_washer' => false, 'requires_dryer' => false]);

    return array_merge([
        'operation_id' => (string) \Illuminate\Support\Str::uuid(),
        'customer_id' => $customer->id,
        'transaction_type' => 'drop_off',
        'service_id' => $service->id,
        'service_amount' => 100,
        'total_amount' => 100,
        'cash_tendered' => 200,
    ], $overrides);
}

it('saves a transaction whose total matches stored prices', function () {
    $this->actingAs(User::factory()->create(['role' => 'staff']))
        ->postJson('/ajax/staff/transactions', pricingPayload())
        ->assertOk();
});

it('rejects a tampered total', function () {
    $this->actingAs(User::factory()->create(['role' => 'staff']))
        ->postJson('/ajax/staff/transactions', pricingPayload(['total_amount' => 1, 'cash_tendered' => 1]))
        ->assertStatus(422);
});

it('rejects a self-service charge that does not match the machine rates', function () {
    $machineId = DB::table('machines')->insertGetId(['name' => 'Washer 1', 'type' => 'washer', 'size' => 'titan', 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs(User::factory()->create(['role' => 'staff']))
        ->postJson('/ajax/staff/transactions', pricingPayload([
            'transaction_type' => 'self_service',
            'service_id' => null,
            'machines' => [['machine_id' => $machineId]],
            'service_amount' => 1,
            'total_amount' => 1,
            'cash_tendered' => 1,
        ]))
        ->assertStatus(422);
});
