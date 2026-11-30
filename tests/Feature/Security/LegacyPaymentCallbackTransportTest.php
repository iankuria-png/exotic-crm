<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\VerifyLegacyPaymentCallback;
use App\Services\Messaging\Sidecar\HmacSigner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class LegacyPaymentCallbackTransportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.django.callback_secret' => 'local-test-secret', 'services.django.callback_previous_secret' => null]);
        Cache::flush();
    }

    private function invoke(string $path, array $headers, string $body = '{"payment_id":2832,"status":"completed"}'): Response
    {
        $request = Request::create($path, 'POST', [], [], [], [], $body);
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return (new VerifyLegacyPaymentCallback(new HmacSigner))->handle($request, fn () => new Response('accepted', 204));
    }

    public function test_provider_header_cannot_bypass_internal_updater_authentication(): void
    {
        $response = $this->invoke('/api/payment/update', ['X-KopoKopo-Signature' => 'forged', 'X-Exotic-Callback-Id' => 'test-id']);
        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('invalid_signature', json_decode($response->getContent(), true)['error_code']);
    }

    public function test_provider_header_without_callback_id_is_rejected_on_updater(): void
    {
        $this->assertSame(422, $this->invoke('/api/payment/update', ['X-KopoKopo-Signature' => 'forged'])->getStatusCode());
    }

    public function test_provider_callback_can_reach_its_controller_signature_verifier(): void
    {
        // This confirms delegation only; the controller must cryptographically verify it.
        $this->assertSame(204, $this->invoke('/api/payment-callback', ['X-KopoKopo-Signature' => 'provider-signature'])->getStatusCode());
    }

    public function test_valid_internal_message_is_accepted_and_changed_id_does_not_allow_replay(): void
    {
        $body = '{"payment_id":2832,"status":"completed"}';
        $signature = (new HmacSigner)->sign($body, 'local-test-secret');
        $headers = ['X-Signature' => $signature, 'X-Exotic-Callback-Id' => 'first-id'];
        $this->assertSame(204, $this->invoke('/api/payment/update', $headers, $body)->getStatusCode());
        $headers['X-Exotic-Callback-Id'] = 'changed-id';
        $response = $this->invoke('/api/payment/update', $headers, $body);
        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('duplicate_callback', json_decode($response->getContent(), true)['error_code']);
        $headers['X-Signature'] = str_replace(',', ', ', $signature);
        $headers['X-Exotic-Callback-Id'] = 'third-id';
        $this->assertSame(409, $this->invoke('/api/payment/update', $headers, $body)->getStatusCode());
    }

    public function test_invalid_internal_signature_is_rejected(): void
    {
        $this->assertSame(401, $this->invoke('/api/payment/update', ['X-Signature' => 'invalid', 'X-Exotic-Callback-Id' => 'test-id'])->getStatusCode());
    }
}
