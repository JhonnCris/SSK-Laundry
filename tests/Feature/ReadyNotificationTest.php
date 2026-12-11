<?php

use App\Mail\LaundryReadyMail;
use App\Models\Customer;
use App\Models\LaundryTransaction;
use App\Models\User;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function processingOrder(array $customer): LaundryTransaction
{
    $c = Customer::create($customer);

    $order = LaundryTransaction::create([
        'customer_id' => $c->id, 'transaction_type' => 'drop_off', 'status' => 'processing',
        'payment_status' => 'paid', 'subtotal' => 50, 'total_amount' => 50,
    ]);
    $order->forceFill(['requires_washer_snapshot' => false, 'requires_dryer_snapshot' => false])->save();

    return $order;
}

function markReady(LaundryTransaction $order)
{
    return test()->actingAs(User::factory()->create(['role' => 'staff']))
        ->patchJson("/ajax/staff/transactions/{$order->id}/status", ['status' => 'ready_for_pickup']);
}

it('emails and texts the customer when the order is ready for pickup', function () {
    Mail::fake();
    config(['mail.default' => 'smtp', 'services.sms.driver' => 'android', 'services.sms.android_url' => 'http://phone.local:8080/message']);
    Http::fake(['phone.local:8080/*' => Http::response(['id' => 1], 202)]);
    $order = processingOrder(['name' => 'Ana', 'contact_number' => '09171234567', 'email' => 'ana@example.com']);

    markReady($order)->assertOk()->assertJsonPath('notify.email', 'sent')->assertJsonPath('notify.sms', 'sent');

    Mail::assertSent(LaundryReadyMail::class, fn ($m) => $m->hasTo('ana@example.com'));
    Http::assertSent(fn ($r) => $r['phoneNumbers'] === ['+639171234567'] && str_contains($r['message'], 'ready for pickup'));
    expect($order->fresh()->email_sent_at)->not->toBeNull()->and($order->fresh()->sms_sent_at)->not->toBeNull();
});

it('skips channels the customer has no contact for and does not resend', function () {
    Mail::fake();
    config(['mail.default' => 'smtp']);
    $order = processingOrder(['name' => 'No Contact']);

    markReady($order)->assertOk()->assertJsonPath('notify.email', 'skipped')->assertJsonPath('notify.sms', 'skipped');
    Mail::assertNothingSent();
});

it('still changes the status when email delivery fails', function () {
    config(['mail.default' => 'smtp']);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
    $order = processingOrder(['name' => 'Ana', 'email' => 'ana@example.com']);

    markReady($order)->assertOk()->assertJsonPath('notify.email', 'failed');
    expect($order->fresh()->status)->toBe('ready_for_pickup');
});

it('normalizes Philippine mobile numbers', function () {
    $sms = new SmsService;

    expect($sms->normalize('0917 123 4567'))->toBe('+639171234567')
        ->and($sms->normalize('639171234567'))->toBe('+639171234567')
        ->and($sms->normalize('12345'))->toBeNull();
});

it('treats a repeated status request as a harmless no-op', function () {
    $order = processingOrder(['name' => 'Repeat']);

    test()->actingAs(User::factory()->create(['role' => 'staff']))
        ->patchJson("/ajax/staff/transactions/{$order->id}/status", ['status' => 'processing'])
        ->assertOk()
        ->assertJsonPath('message', 'Already up to date.');
});

it('uses the SMS Gateway cloud message format when the URL is the cloud endpoint', function () {
    config(['services.sms.driver' => 'android', 'services.sms.android_url' => 'https://api.sms-gate.app/3rdparty/v1/messages', 'services.sms.android_user' => 'u', 'services.sms.android_password' => 'p']);
    Http::fake(['api.sms-gate.app/*' => Http::response(['id' => 'abc'], 202)]);

    expect(app(SmsService::class)->send('09602457559', 'Your laundry is ready'))->toBeTrue();

    Http::assertSent(fn ($r) => $r->url() === 'https://api.sms-gate.app/3rdparty/v1/messages'
        && $r['textMessage']['text'] === 'Your laundry is ready'
        && $r['phoneNumbers'] === ['+639602457559']
        && $r->hasHeader('Authorization'));
});
