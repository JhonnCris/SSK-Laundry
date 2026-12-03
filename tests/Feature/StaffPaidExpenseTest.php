<?php

use App\Models\BillStatement;
use App\Models\RecurringBill;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('records an on-duty staff paid expense once with staff accountability', function () {
    $user = User::factory()->create(['role' => 'staff']);
    $staff = Staff::create(['name' => $user->name, 'email' => $user->email, 'password' => $user->password]);
    DB::table('staff_attendance')->insert(['staff_id' => $staff->id, 'clock_in' => now(), 'work_date' => today(), 'created_at' => now(), 'updated_at' => now()]);
    $body = ['description' => 'Water refill', 'category' => 'utilities', 'amount' => 75, 'paid_on' => today()->toDateString(), 'reference_no' => 'REC-001', 'client_token' => 'staff-expense-first-token'];

    $this->actingAs($user)->postJson('/ajax/staff/expenses', $body)->assertCreated();
    $this->actingAs($user)->postJson('/ajax/staff/expenses', $body)->assertStatus(409);
    $this->actingAs($user)->postJson('/ajax/staff/expenses', array_merge($body, ['client_token' => 'staff-expense-second-token']))->assertCreated();

    $this->assertDatabaseCount('finance_transactions', 2);

    $admin = User::factory()->create(['role' => 'admin']);
    $metrics = $this->actingAs($admin)->getJson('/ajax/admin/bootstrap?from='.today()->toDateString().'&to='.today()->toDateString())
        ->assertOk()->json('metrics');
    expect((float) $metrics['paid_expenses'])->toBe(150.0)
        ->and((float) $metrics['cash_less_expenses'])->toBe(-150.0);
});

it('lets on-duty staff record a bounded payment against an existing bill statement', function () {
    $user = User::factory()->create(['role' => 'staff']);
    $staff = Staff::create(['name' => $user->name, 'email' => $user->email, 'password' => $user->password]);
    DB::table('staff_attendance')->insert(['staff_id' => $staff->id, 'clock_in' => now(), 'work_date' => today(), 'created_at' => now(), 'updated_at' => now()]);
    $bill = RecurringBill::create(['name' => 'Staff bill payment test', 'category' => 'utilities', 'is_active' => true]);
    $statement = BillStatement::create(['recurring_bill_id' => $bill->id, 'period_month' => today()->format('Y-m'), 'amount_due' => 100, 'due_date' => today()]);

    $first = ['amount' => 60, 'paid_on' => today()->toDateString(), 'client_token' => 'staff-bill-first-token'];
    $this->actingAs($user)->postJson("/ajax/staff/bill-statements/{$statement->id}/payments", $first)->assertCreated();
    $this->actingAs($user)->postJson("/ajax/staff/bill-statements/{$statement->id}/payments", $first)->assertStatus(409);
    $this->actingAs($user)->postJson("/ajax/staff/bill-statements/{$statement->id}/payments", ['amount' => 50, 'paid_on' => today()->toDateString(), 'client_token' => 'staff-bill-second-token'])->assertStatus(422);

    $this->assertDatabaseHas('finance_transactions', ['bill_statement_id' => $statement->id, 'staff_id' => $staff->id, 'amount' => 60]);
});
