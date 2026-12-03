<?php

use App\Models\Customer;
use App\Models\FinanceTransaction;
use App\Models\LaundryTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('separates order-date sales from cash collected on a later release date', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $customer = Customer::create(['name' => 'Reporting Customer', 'contact_number' => '09000000004']);
    $saleDate = now()->subDay()->startOfDay();
    $collectionDate = now()->startOfDay();

    $paidOrder = LaundryTransaction::create([
        'customer_id' => $customer->id,
        'transaction_type' => 'drop_off',
        'status' => 'claimed',
        'payment_status' => 'paid',
        'subtotal' => 100,
        'total_amount' => 100,
    ]);
    $releaseOrder = LaundryTransaction::create([
        'customer_id' => $customer->id,
        'transaction_type' => 'drop_off',
        'status' => 'claimed',
        'payment_status' => 'paid',
        'subtotal' => 70,
        'total_amount' => 70,
    ]);
    $unpaidOrder = LaundryTransaction::create([
        'customer_id' => $customer->id,
        'transaction_type' => 'drop_off',
        'status' => 'ready_for_pickup',
        'payment_status' => 'unpaid',
        'subtotal' => 45,
        'total_amount' => 45,
    ]);
    DB::table('laundry_transactions')->where('id', $paidOrder->id)->update(['created_at' => $saleDate, 'updated_at' => $saleDate]);
    DB::table('laundry_transactions')->where('id', $releaseOrder->id)->update(['created_at' => $saleDate, 'updated_at' => $collectionDate]);
    DB::table('laundry_transactions')->where('id', $unpaidOrder->id)->update(['created_at' => $saleDate, 'updated_at' => $saleDate]);

    FinanceTransaction::create(['type' => 'income', 'description' => "Laundry order #{$paidOrder->id}", 'amount' => 100, 'laundry_transaction_id' => $paidOrder->id, 'transaction_date' => $saleDate->toDateString()]);
    FinanceTransaction::create(['type' => 'income', 'description' => "Laundry order #{$releaseOrder->id} (paid on release)", 'amount' => 70, 'laundry_transaction_id' => $releaseOrder->id, 'transaction_date' => $collectionDate->toDateString()]);
    FinanceTransaction::create(['type' => 'expense', 'description' => 'Electricity', 'category' => 'utilities', 'amount' => 20, 'transaction_date' => $collectionDate->toDateString()]);

    $metrics = $this->actingAs($admin)->getJson('/ajax/admin/bootstrap?from='.$collectionDate->toDateString().'&to='.$collectionDate->toDateString())
        ->assertOk()->json('metrics');

    expect((float) $metrics['total_sales'])->toBe(0.0)
        ->and((float) $metrics['cash_received'])->toBe(70.0)
        ->and((float) $metrics['payments_collected_on_retrieval'])->toBe(70.0)
        ->and((float) $metrics['outstanding_payments'])->toBe(45.0)
        ->and((float) $metrics['paid_expenses'])->toBe(20.0)
        ->and((float) $metrics['cash_less_expenses'])->toBe(50.0);
});

it('calculates outstanding drop-off balances at the report cutoff before a later collection', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $customer = Customer::create(['name' => 'Cutoff Customer', 'contact_number' => '09000000005']);
    $saleDate = now()->subDays(2)->startOfDay();
    $collectionDate = now()->subDay()->startOfDay();

    $order = LaundryTransaction::create([
        'customer_id' => $customer->id,
        'transaction_type' => 'drop_off',
        'status' => 'claimed',
        'payment_status' => 'paid',
        'subtotal' => 80,
        'total_amount' => 80,
    ]);
    DB::table('laundry_transactions')->where('id', $order->id)->update(['created_at' => $saleDate, 'updated_at' => $collectionDate]);
    FinanceTransaction::create([
        'type' => 'income',
        'description' => "Laundry order #{$order->id} (paid on release)",
        'amount' => 80,
        'laundry_transaction_id' => $order->id,
        'transaction_date' => $collectionDate->toDateString(),
    ]);

    $response = $this->actingAs($admin)->getJson('/ajax/admin/bootstrap?from='.$saleDate->toDateString().'&to='.$saleDate->toDateString())
        ->assertOk();

    expect((float) $response->json('metrics.total_sales'))->toBe(80.0)
        ->and((float) $response->json('metrics.cash_received'))->toBe(0.0)
        ->and((float) $response->json('metrics.outstanding_payments'))->toBe(80.0)
        ->and((float) $response->json('outstanding_payments.0.outstanding_amount'))->toBe(80.0);
});
