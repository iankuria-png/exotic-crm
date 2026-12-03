<?php

namespace App\Billing\Providers\ClickPesa;

use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use stdClass;

class ClickPesaCollection
{
    private const BASE_URL = 'https://api.clickpesa.com/third-parties/';

    public static function orderReference(Payment $payment): string
    {
        return 'EXCP'.strtoupper(substr(hash('sha256', (string) $payment->transaction_uuid), 0, 16));
    }

    public function initiate(Payment $payment, array $credentials): array
    {
        $phone = (string) $payment->phone;
        if ($payment->currency !== 'TZS' || !preg_match('/^255[67][0-9]{8}$/D', $phone) || (float) $payment->amount <= 0) {
            throw new InvalidArgumentException('ClickPesa requires a positive TZS amount and a Tanzanian mobile number.');
        }

        $payload = [
            'amount' => number_format((float) $payment->amount, 2, '.', ''),
            'currency' => 'TZS',
            'orderReference' => self::orderReference($payment),
            'phoneNumber' => $phone,
        ];
        if (!empty($credentials['checksum_key'])) {
            $payload['checksum'] = $this->checksum((object) $payload, $credentials['checksum_key']);
        }

        $response = $this->authorized($credentials)->post(self::BASE_URL.'payments/initiate-ussd-push-request', $payload);
        if (!$response->successful()) {
            throw new RuntimeException('ClickPesa could not confirm that the mobile money prompt was sent.');
        }
        $result = $response->json();
        if (!is_array($result) || !$this->matchesOrder($result, $payment, $credentials)) {
            throw new RuntimeException('ClickPesa returned an unexpected collection response.');
        }

        return $this->evidence($result);
    }

    public function verify(Payment $payment, array $credentials): array
    {
        $response = $this->authorized($credentials)->get(self::BASE_URL.'payments/'.self::orderReference($payment));
        if ($response->notFound()) {
            return ['status' => 'pending'];
        }
        $rows = $response->json();
        if (!$response->successful() || !is_array($rows) || !array_is_list($rows)) {
            throw new RuntimeException('ClickPesa payment status is temporarily unavailable.');
        }

        $matches = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !$this->matchesOrder($row, $payment, $credentials)) {
                throw new RuntimeException('ClickPesa returned a payment outside the expected order.');
            }

            if (in_array($row['status'] ?? null, ['SUCCESS', 'SETTLED'], true)) {
                if (($row['collectedCurrency'] ?? null) !== 'TZS'
                    || !$this->matchesAmount($row['collectedAmount'] ?? null, number_format((float) $payment->amount, 2, '.', ''))) {
                    throw new RuntimeException('ClickPesa confirmed a different payment amount or currency.');
                }
                $matches[] = $this->evidence($row);
            }
        }

        if (count($matches) > 1) {
            throw new RuntimeException('ClickPesa returned multiple successful transactions for one order.');
        }
        if ($matches !== []) {
            return ['status' => 'completed', 'data' => $matches[0]];
        }
        if (count($rows) === 1 && ($rows[0]['status'] ?? null) === 'FAILED') {
            return ['status' => 'failed', 'data' => $this->evidence($rows[0])];
        }

        return ['status' => 'pending'];
    }

    public function checksum(stdClass $payload, string $key): string
    {
        $body = clone $payload;
        unset($body->checksum, $body->checksumMethod);

        return hash_hmac('sha256', json_encode(
            $this->canonicalize($body),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS
        ), $key);
    }

    private function canonicalize(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->canonicalize(...), $value);
        }
        if (!$value instanceof stdClass) {
            return $value;
        }
        $fields = get_object_vars($value);
        ksort($fields, SORT_STRING);

        return (object) array_map($this->canonicalize(...), $fields);
    }

    private function matchesOrder(array $row, Payment $payment, array $credentials): bool
    {
        return ($row['orderReference'] ?? null) === self::orderReference($payment)
            && ($row['clientId'] ?? null) === $credentials['client_id']
            && is_string($row['id'] ?? null) && trim($row['id']) !== '';
    }

    private function matchesAmount(mixed $amount, string $expected): bool
    {
        if ((!is_int($amount) && !is_string($amount)) || !preg_match('/^\d+(?:\.\d{1,2})?$/D', (string) $amount)) {
            return false;
        }

        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');
        return ltrim($whole, '0').'.'.str_pad($fraction, 2, '0') === ltrim($expected, '0');
    }

    private function evidence(array $row): array
    {
        return array_filter([
            'id' => $row['id'],
            'order_reference' => $row['orderReference'],
            'payment_reference' => $row['paymentReference'] ?? null,
            'channel' => $row['channel'] ?? null,
            'status' => $row['status'] ?? null,
            'amount' => $row['collectedAmount'] ?? null,
            'currency' => $row['collectedCurrency'] ?? null,
        ], static fn ($value) => is_string($value) || is_int($value));
    }

    private function authorized(array $credentials): PendingRequest
    {
        $cacheKey = 'clickpesa:authorization:'.hash('sha256', $credentials['client_id']."\n".$credentials['api_key']);
        $authorization = Cache::get($cacheKey);
        if (!is_string($authorization)) {
            $authorization = Cache::lock($cacheKey.':lock', 15)->block(8, fn () => Cache::remember(
                $cacheKey,
                now()->addMinutes(55),
                fn () => $this->generateToken($credentials)
            ));
        }

        return $this->request()->withHeaders(['Authorization' => $authorization]);
    }

    private function generateToken(array $credentials): string
    {
        $response = $this->request()->withHeaders([
            'client-id' => $credentials['client_id'],
            'api-key' => $credentials['api_key'],
        ])->post(self::BASE_URL.'generate-token');
        $token = $response->json('token');
        if (!$response->successful() || $response->json('success') !== true
            || !is_string($token) || !preg_match('/^Bearer [A-Za-z0-9._-]+$/D', $token)) {
            throw new RuntimeException('ClickPesa authorization is temporarily unavailable.');
        }

        return $token;
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting();
    }
}
