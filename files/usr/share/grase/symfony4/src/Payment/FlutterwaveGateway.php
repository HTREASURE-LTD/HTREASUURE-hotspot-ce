<?php

namespace App\Payment;

use App\Entity\Setting;
use App\Util\SettingsUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Flutterwave Standard (v3): create a payment link, send the customer there, then
 * verify by our tx_ref server side. https://developer.flutterwave.com/docs/flutterwave-standard-1
 */
class FlutterwaveGateway implements PaymentGateway
{
    public const API = 'https://api.flutterwave.com/v3';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsUtils $settings,
    ) {
    }

    public function id(): string
    {
        return 'flutterwave';
    }

    public function label(): string
    {
        return 'Flutterwave';
    }

    private function secret(): string
    {
        return trim((string) $this->settings->getSettingValue(Setting::PAYMENTS_FLUTTERWAVE_SECRET));
    }

    public function isConfigured(): bool
    {
        return '' !== $this->secret();
    }

    public function isTestMode(): bool
    {
        return str_contains($this->secret(), '_TEST-');
    }

    public function initialize(array $payment, string $callbackUrl, string $title): string
    {
        $data = $this->call('POST', '/payments', ['json' => [
            'tx_ref'         => $payment['reference'],
            'amount'         => number_format(((int) $payment['amount_kobo']) / 100, 2, '.', ''), // naira
            'currency'       => 'NGN',
            'redirect_url'   => $callbackUrl,
            'customer'       => ['email' => $payment['email']],
            'customizations' => ['title' => $title, 'description' => $payment['plan_name']],
            'meta'           => ['plan' => $payment['plan_name']],
        ]]);
        $url = $data['data']['link'] ?? null;
        if (!is_string($url) || !str_starts_with($url, 'https://')) {
            throw new PaymentException('Flutterwave did not return a checkout link');
        }

        return $url;
    }

    public function verify(string $reference): VerifyResult
    {
        try {
            $data = $this->call('GET', '/transactions/verify_by_reference', ['query' => ['tx_ref' => $reference]])['data'] ?? [];
        } catch (PaymentException $e) {
            // Not found yet: the customer has not paid (or abandoned the checkout)
            if (str_contains(strtolower($e->getMessage()), 'no transaction')) {
                return new VerifyResult(VerifyResult::PENDING, message: 'No transaction yet');
            }
            throw $e;
        }
        if (($data['tx_ref'] ?? null) !== $reference) {
            return new VerifyResult(VerifyResult::FAILED, message: 'Reference does not match');
        }
        $status = match ($data['status'] ?? '') {
            'successful' => VerifyResult::SUCCESS,
            'failed', 'cancelled' => VerifyResult::FAILED,
            default => VerifyResult::PENDING,
        };

        return new VerifyResult(
            $status,
            (int) round(((float) ($data['amount'] ?? 0)) * 100),
            strtoupper((string) ($data['currency'] ?? '')),
            isset($data['id']) ? (string) $data['id'] : null,
            isset($data['processor_response']) ? mb_substr((string) $data['processor_response'], 0, 200) : null,
        );
    }

    /**
     * Flutterwave sends the secret hash set in its dashboard in the verif-hash
     * header; the payment is then verified through the API, never from the body
     */
    public function webhookReference(Request $request): ?string
    {
        $expected = trim((string) $this->settings->getSettingValue(Setting::PAYMENTS_FLUTTERWAVE_HASH));
        $given = (string) $request->headers->get('verif-hash', '');
        if ('' === $expected || '' === $given || !hash_equals($expected, $given)) {
            return null;
        }
        $event = json_decode($request->getContent(), true);
        if (!is_array($event) || ($event['event'] ?? '') !== 'charge.completed') {
            return null;
        }
        $reference = $event['data']['tx_ref'] ?? null;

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
            throw new PaymentException('Flutterwave request failed: ' . $e->getMessage(), 0, $e);
        }
        if (($data['status'] ?? null) !== 'success') {
            throw new PaymentException('Flutterwave: ' . mb_substr((string) ($data['message'] ?? 'request refused'), 0, 200));
        }

        return $data;
    }
}
