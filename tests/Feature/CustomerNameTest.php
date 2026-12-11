<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function staffForNames(): User
{
    return User::factory()->create(['role' => 'staff']);
}

it('stores the name as first, middle and last parts and builds the display name', function () {
    $response = $this->actingAs(staffForNames())->postJson('/ajax/staff/customers', [
        'first_name' => 'Juan', 'middle_name' => 'Dela', 'last_name' => 'Cruz', 'contact_number' => '09171234567',
    ])->assertCreated();

    $customer = Customer::find($response->json('customer.id'));
    expect($customer->first_name)->toBe('Juan')
        ->and($customer->middle_name)->toBe('Dela')
        ->and($customer->last_name)->toBe('Cruz')
        ->and($customer->name)->toBe('Juan Dela Cruz');
});

it('works without a middle name and trims stray spaces', function () {
    $response = $this->actingAs(staffForNames())->postJson('/ajax/staff/customers', [
        'first_name' => '  Ana ', 'last_name' => ' Reyes ', 'contact_number' => '0917',
    ])->assertCreated();

    expect($response->json('customer.name'))->toBe('Ana Reyes')
        ->and($response->json('customer.middle_name'))->toBeNull();
});

it('requires a first name and allows optional last name and phone', function () {
    $staff = staffForNames();

    $this->actingAs($staff)->postJson('/ajax/staff/customers', ['first_name' => 'Juan'])
        ->assertStatus(201);
    $this->actingAs($staff)->postJson('/ajax/staff/customers', ['last_name' => 'Cruz', 'contact_number' => '0917'])
        ->assertStatus(422)->assertJsonValidationErrors('first_name');
});

it('still accepts a customer created with only a display name (older records)', function () {
    $customer = Customer::create(['name' => 'Legacy Customer', 'contact_number' => '0900']);

    expect($customer->fresh()->name)->toBe('Legacy Customer')->and($customer->first_name)->toBeNull();
});

it('refuses a customer who already exists, even when the phone is written differently', function () {
    $staff = staffForNames();
    $first = $this->actingAs($staff)->postJson('/ajax/staff/customers', ['first_name' => 'Ana', 'last_name' => 'Reyes', 'contact_number' => '09171234567'])->assertCreated();

    $this->actingAs($staff)->postJson('/ajax/staff/customers', ['first_name' => ' ana ', 'last_name' => 'REYES', 'contact_number' => '+63 917 123 4567'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'duplicate')
        ->assertJsonPath('customer.id', $first->json('customer.id'));

    expect(Customer::count())->toBe(1);
});

it('asks for confirmation when a different person uses the same phone, then allows it', function () {
    $staff = staffForNames();
    $this->actingAs($staff)->postJson('/ajax/staff/customers', ['first_name' => 'Ana', 'last_name' => 'Reyes', 'contact_number' => '09171234567'])->assertCreated();
    $other = ['first_name' => 'Ben', 'last_name' => 'Reyes', 'contact_number' => '09171234567'];

    $this->actingAs($staff)->postJson('/ajax/staff/customers', $other)->assertStatus(409)->assertJsonPath('code', 'phone_shared');
    expect(Customer::count())->toBe(1);

    $this->actingAs($staff)->postJson('/ajax/staff/customers', $other + ['confirm_shared_phone' => true])->assertCreated();
    expect(Customer::count())->toBe(2);
});

it('lists duplicate customers without changing anything', function () {
    Customer::create(['first_name' => 'Ana', 'last_name' => 'Reyes', 'contact_number' => '09171234567']);
    Customer::create(['first_name' => 'Ana', 'last_name' => 'Reyes', 'contact_number' => '+639171234567']);
    Customer::create(['first_name' => 'Ben', 'last_name' => 'Reyes', 'contact_number' => '09171234567']);

    $this->artisan('customers:duplicates')->expectsOutputToContain('Ana Reyes')->assertSuccessful();
    expect(Customer::count())->toBe(3);
});

it('creates an inline customer on order submission and rolls back on failure', function () {
    $staff = staffForNames();
    $this->actingAs($staff)->postJson('/ajax/staff/attendance/clock-in')->assertOk();
    $cat = \App\Models\InventoryCategory::create(['name' => 'Detergents', 'slug' => 'detergents']);
    $item = \App\Models\InventoryItem::create([
        'inventory_category_id' => $cat->id,
        'name' => 'Ariel Sachet',
        'unit' => 'sachet',
        'unit_price' => 15,
        'quantity_on_hand' => 10,
        'reorder_level' => 2,
        'status' => 'active',
    ]);

    // Failed submission (cash < total) must not create an orphaned customer.
    $this->actingAs($staff)->postJson('/ajax/staff/transactions', [
        'operation_id' => (string) \Illuminate\Support\Str::uuid(),
        'customer_name' => 'Orphan Check',
        'transaction_type' => 'drop_off',
        'service_amount' => 0,
        'items' => [['inventory_item_id' => $item->id, 'quantity' => 1]],
        'total_amount' => 15,
        'cash_tendered' => 5,
    ])->assertStatus(422);

    expect(Customer::query()->where('first_name', 'Orphan Check')->exists())->toBeFalse();

    // Valid inline customer submission creates customer and order, and returns customer on transaction.
    $res = $this->actingAs($staff)->postJson('/ajax/staff/transactions', [
        'operation_id' => (string) \Illuminate\Support\Str::uuid(),
        'customer_name' => 'Anne Tanola',
        'transaction_type' => 'drop_off',
        'service_amount' => 0,
        'items' => [['inventory_item_id' => $item->id, 'quantity' => 1]],
        'total_amount' => 15,
        'cash_tendered' => 20,
    ])->assertOk();

    expect($res->json('transaction.customer.name'))->toBe('Anne Tanola');
    expect(Customer::query()->where('first_name', 'Anne Tanola')->exists())->toBeTrue();
});
