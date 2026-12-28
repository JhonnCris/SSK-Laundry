<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('records pieces and derives the amount for the owner activity log', function (string $direction) {
    $staff = User::factory()->create(['role' => 'staff']);
    $this->actingAs($staff)->postJson('/ajax/staff/coin-movements', [
        'direction' => $direction,
        'counts' => [1 => 0, 5 => 10, 10 => 5, 20 => 0],
        'amount_php' => 999,
    ])->assertCreated()->assertJsonPath('amount_php', 100);

    $entry = AuditLog::where('action', 'coins.'.$direction)->sole();
    expect($entry->user_id)->toEqual($staff->id)
        ->and($entry->context)->toEqual(['PHP_5_pcs' => 10, 'PHP_10_pcs' => 5, 'pieces' => 15, 'amount_php' => 100]);
})->with(['collected', 'sent_to_cashier']);

it('rejects invalid coin counts', function (array $counts) {
    $this->actingAs(User::factory()->create(['role' => 'staff']))
        ->postJson('/ajax/staff/coin-movements', ['direction' => 'collected', 'counts' => $counts])
        ->assertUnprocessable();
    expect(AuditLog::where('action', 'coins.collected')->exists())->toBeFalse();
})->with([[[5 => 0]], [[2 => 1]], [[10 => -1]], [[5 => 1.5]]]);

it('requires staff to clock in before recording coins', function () {
    $this->offDuty = true;
    $this->actingAs(User::factory()->create(['role' => 'staff']))
        ->postJson('/ajax/staff/coin-movements', ['direction' => 'collected', 'counts' => [10 => 1]])
        ->assertForbidden();
});
