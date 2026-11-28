<?php

namespace App\Payment;

use App\Entity\Setting;
use App\Util\SettingsUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Paystack Standard: initialize a transaction, send the customer to its hosted
 * checkout, then verify it server side. https://paystack.com/docs/api/transaction/
 */
class PaystackGateway implements PaymentGateway
{
    public const API = 'https://api.paystack.co';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsUtils $settings,
    ) {
    }

    public function id(): string
    {
        return 'paystack';
    }

    public function label(): string
    {
        return 'Paystack';
    }

    private function secret(): string
    {
        return trim((string) $this->settings->getSettingValue(Setting::PAYMENTS_PAYSTACK_SECRET));
    }

    public function isConfigured(): bool
    {
        return '' !== $this->secret();
    }

    public function isTestMode(): bool
    {
        return str_starts_with($this->secret(), 'sk_test_');
    }

    public function initialize(array $payment, string $callbackUrl, string $title): string
    {
        $data = $this->call('POST', '/transaction/initialize', ['json' => [
            'email'        => $payment['email'],
            'amount'       => (int) $payment['amount_kobo'], // kobo
            'currency'     => 'NGN',
            'reference'    => $payment['reference'],
            'callback_url' => $callbackUrl,
            'metadata'     => ['plan' => $payment['plan_name'], 'custom_fields' => [
                ['display_name' => 'Plan', 'variable_name' => 'plan', 'value' => $payment['plan_name']],
            ]],
        ]]);
        $url = $data['data']['authorization_url'] ?? null;
        if (!is_string($url) || !str_starts_with($url, 'https://')) {
            throw new PaymentException('Paystack did not return a checkout URL');
        }

        return $url;
    }

    public function verify(string $reference): VerifyResult
    {
        $data = $this->call('GET', '/transaction/verify/' . rawurlencode($reference))['data'] ?? [];
        if (($data['reference'] ?? null) !== $reference) {
            return new VerifyResult(VerifyResult::FAILED, message: 'Reference does not match');
        }
        $status = match ($data['status'] ?? '') {
            'success' => VerifyResult::SUCCESS,
            'failed', 'reversed', 'abandoned' => VerifyResult::FAILED,
            default => VerifyResult::PENDING, // ongoing, pending, processing, queued
        };

        return new VerifyResult(
            $status,
            (int) ($data['amount'] ?? 0),
            strtoupper((string) ($data['currency'] ?? '')),
            isset($data['id']) ? (string) $data['id'] : null,
            isset($data['gateway_response']) ? mb_substr((string) $data['gateway_response'], 0, 200) : null,
        );
    }

    /**
     * Paystack signs the raw body with HMAC-SHA512 using the secret key
     * (header x-paystack-signature)
     */
    public function webhookReference(Request $request): ?string
    {
        $signature = (string) $request->headers->get('x-paystack-signature', '');
        $secret = $this->secret();
        if ('' === $secret || '' === $signature
            || !hash_equals(hash_hmac('sha512', $request->getContent(), $secret), strtolower($signature))) {
            return null;
        }
        $event = json_decode($request->getContent(), true);
        if (!is_array($event) || ($event['event'] ?? '') !== 'charge.success') {
            return null;
        }
        $reference = $event['data']['reference'] ?? null;

        return is_string($reference) ? $reference : null;
    }

    private function call(string $method, string $path, array $options = []): array
    {
        try {
            $response = $this->httpClient->request($method, self::API . $path, $options + [
                'headers' => ['Authorization' => 'Bearer ' . $this->secret()],
                'timeout' => 20,
            ]);
            $data = $response->toArray(false);
        } catch (ExceptionInterface $e) {
            throw new PaymentException('Paystack request failed: ' . $e->getMessage(), 0, $e);
        }
        if (true !== ($data['status'] ?? null)) {
            throw new PaymentException('Paystack: ' . mb_substr((string) ($data['message'] ?? 'request refused'), 0, 200));
        }

        return $data;
    }
}
