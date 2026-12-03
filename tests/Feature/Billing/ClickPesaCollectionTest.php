<?php

namespace Tests\Feature\Billing;

use App\Billing\Providers\ClickPesa\ClickPesaCollection;
use App\Billing\Support\ProviderProfileManager;
use App\Models\BillingMarketProviderBinding;
use App\Models\ContactUnlockPricingRule;
use App\Models\Payment;
use App\Models\Platform;
use App\Models\VisitorContactUnlock;
use App\Services\Routing\ProviderRoutingDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClickPesaCollectionTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.clickpesa.com/third-parties/';
    private const CALLBACK = '/api/billing/clickpesa/callback';
    private const CREDENTIALS = ['client_id' => 'test-client', 'api_key' => 'test-key', 'checksum_key' => 'test-checksum'];

    public function test_one_push_and_authenticated_completion_keep_both_reconciliation_references(): void
    {
        [$payment, $context, $unlock] = $this->collectionFixture();
        $reference = ClickPesaCollection::orderReference($payment);

        Http::preventStrayRequests();
        Http::fake([
            self::API.'generate-token' => function ($request) {
                $this->assertTrue($request->hasHeader('client-id', 'test-client'));
                $this->assertTrue($request->hasHeader('api-key', 'test-key'));

                return Http::response(['success' => true, 'token' => 'Bearer mock.jwt.token']);
            },
            self::API.'payments/initiate-ussd-push-request' => function ($request) use ($reference) {
                $this->assertTrue($request->hasHeader('Authorization', 'Bearer mock.jwt.token'));
                $this->assertSame('255712345678', $request['phoneNumber']);
                $this->assertSame('1000.00', $request['amount']);
                $this->assertSame('TZS', $request['currency']);
                $this->assertSame($reference, $request['orderReference']);
                $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $request['checksum']);

                return Http::response($this->providerResult($reference, 'PROCESSING'));
            },
            self::API.'payments/'.$reference => Http::response([$this->providerResult($reference, 'SUCCESS')]),
        ]);

        $dispatcher = app(ProviderRoutingDispatcher::class);
        $action = $dispatcher->dispatch($payment, $context);
        $this->assertSame('stk_pending', $action['type']);
        $this->assertSame($action, $dispatcher->dispatch($payment, $context));
        $this->assertSame('pending', $payment->fresh()->status);
        Http::assertSentCount(2);

        $payload = ['event' => 'PAYMENT RECEIVED', 'data' => ['orderReference' => $reference, 'status' => 'SUCCESS']];
        $this->postJson(self::CALLBACK, $payload)->assertUnauthorized();
        Http::assertSentCount(2);

        $this->postJson(self::CALLBACK, $this->sign($payload))->assertOk();
        $this->assertSame('completed', $payment->fresh()->status);
        $this->assertSame(VisitorContactUnlock::STATUS_ACTIVE, $unlock->fresh()->status);
        $this->assertDatabaseHas('billing_provider_transactions', [
            'payment_id' => $payment->id,
            'provider_transaction_id' => $reference,
            'provider_reported_transaction_id' => 'clickpesa-transaction',
            'normalized_status' => 'completed',
        ]);
        $expiresAt = $unlock->fresh()->expires_at->toDateTimeString();

        $this->travel(20)->seconds();
        $this->postJson(self::CALLBACK, $this->sign($payload))->assertOk();
        $this->assertSame($expiresAt, $unlock->fresh()->expires_at->toDateTimeString());
        Http::assertSentCount(4);
    }

    public function test_tanzania_hides_pawapay_when_only_clickpesa_is_configured(): void
    {
        [$payment] = $this->collectionFixture();
        $market = $payment->platform;
        app(\App\Services\FeatureSettingsService::class)->set('contact_unlock.sandbox_only', false);
        $billing = \Mockery::mock(\App\Services\BillingModeService::class);
        $billing->shouldReceive('providerContext')->with($market, 'pawapay', true, 'production', 'contact_unlock')
            ->once()->andThrow(new \InvalidArgumentException('Provider disabled'));
        $billing->shouldReceive('providerContext')->with($market, 'clickpesa', true, 'production', 'contact_unlock')
            ->once()->andReturn([]);
        $this->app->instance(\App\Services\BillingModeService::class, $billing);

        $providers = app(\App\Services\ContactUnlockPricingService::class)->providerOptions($market);

        $this->assertSame(['clickpesa'], array_column($providers, 'key'));
    }

    public function test_callback_cannot_confirm_a_short_payment_even_without_checksum(): void
    {
        [$payment, $context, $unlock] = $this->collectionFixture(false);
        $reference = ClickPesaCollection::orderReference($payment);
        Http::preventStrayRequests();
        Http::fake([
            self::API.'generate-token' => Http::response(['success' => true, 'token' => 'Bearer mock.jwt.token']),
            self::API.'payments/initiate-ussd-push-request' => Http::response($this->providerResult($reference, 'PROCESSING')),
            self::API.'payments/'.$reference => Http::response([$this->providerResult($reference, 'SETTLED', 999)]),
        ]);

        app(ProviderRoutingDispatcher::class)->dispatch($payment, $context);
        $this->postJson(self::CALLBACK, ['event' => 'PAYMENT RECEIVED', 'data' => [
            'orderReference' => $reference, 'collectedAmount' => '1000',
        ]])->assertServiceUnavailable();
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNotSame(VisitorContactUnlock::STATUS_ACTIVE, $unlock->fresh()->status);
        Http::assertSentCount(3);
    }

    private function collectionFixture(bool $checksum = true): array
    {
        $market = Platform::factory()->create(['currency_code' => 'TZS', 'country' => 'Tanzania', 'phone_prefix' => '255']);
        $credentials = $checksum ? self::CREDENTIALS : array_diff_key(self::CREDENTIALS, ['checksum_key' => true]);
        $profile = app(ProviderProfileManager::class)->create([
            'provider_type_key' => 'clickpesa', 'profile_name' => 'ClickPesa Tanzania',
            'country_code' => 'TZ', 'market_id' => $market->id, 'environment' => 'production',
            'active' => true, 'fields' => $credentials,
        ]);
        $binding = BillingMarketProviderBinding::create([
            'market_id' => $market->id, 'provider_profile_id' => $profile->id, 'billing_surface' => 'contact_unlock',
            'enabled' => true, 'self_service_enabled' => true, 'execution_mode' => 'direct', 'priority' => 10,
        ]);
        $payment = Payment::factory()->create([
            'platform_id' => $market->id, 'purpose' => Payment::PURPOSE_VISITOR_CONTACT_UNLOCK,
            'source' => 'website_unlock', 'amount' => 1000, 'currency' => 'TZS', 'phone' => '255712345678',
            'provider_key' => 'clickpesa', 'provider_environment' => 'production', 'status' => 'initiated', 'completed_at' => null,
        ]);
        $rule = ContactUnlockPricingRule::create([
            'platform_id' => $market->id, 'scope' => 'market_pass', 'label' => 'Market pass',
            'amount' => 1000, 'currency' => 'TZS', 'duration_days' => 2, 'is_active' => true,
        ]);
        $unlock = VisitorContactUnlock::create([
            'platform_id' => $market->id, 'payment_id' => $payment->id, 'pricing_rule_id' => $rule->id,
            'scope' => 'market_pass', 'status' => VisitorContactUnlock::STATUS_PENDING_PAYMENT,
            'gross_amount' => 1000, 'credit_amount' => 0, 'amount_due' => 1000,
            'visitor_phone_masked' => '********5678', 'visitor_phone_hash' => str_repeat('a', 64), 'idempotency_key_hash' => str_repeat('b', 64),
            'session_token_hash' => str_repeat('c', 64), 'public_token_hash' => str_repeat('d', 64),
        ]);

        return [$payment, [
            'provider_key' => 'clickpesa', 'environment' => 'production',
            'provider_profile_id' => $profile->id, 'chosen_binding_id' => $binding->id, 'provider_credentials' => $credentials,
        ], $unlock];
    }

    private function providerResult(string $reference, string $status, int $amount = 1000): array
    {
        return [
            'orderReference' => $reference, 'clientId' => 'test-client', 'status' => $status,
            'id' => 'clickpesa-transaction', 'paymentReference' => 'mobile-money-reference',
            'channel' => 'TIGO-PESA', 'collectedAmount' => $amount, 'collectedCurrency' => 'TZS',
        ];
    }

    private function sign(array $payload): array
    {
        $document = json_decode(json_encode($payload, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
        $payload['checksum'] = app(ClickPesaCollection::class)->checksum($document, self::CREDENTIALS['checksum_key']);

        return $payload;
    }
}
