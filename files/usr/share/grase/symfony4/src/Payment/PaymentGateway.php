<?php

namespace App\Payment;

use Symfony\Component\HttpFoundation\Request;

/**
 * A payment provider (Paystack, Flutterwave). Amounts are in kobo, currency NGN.
 */
interface PaymentGateway
{
    /** Short id stored with each payment, e.g. "paystack" */
    public function id(): string;

    /** Name shown to customers and admins */
    public function label(): string;

    /** True when the admin has entered the keys this provider needs */
    public function isConfigured(): bool;

    /** True when the configured key is a test-mode key */
    public function isTestMode(): bool;

    /**
     * Start a payment on the provider and return its hosted checkout URL
     *
     * @throws PaymentException
     */
    public function initialize(array $payment, string $callbackUrl, string $title): string;

    /**
     * Ask the provider for the payment's state; never trust what the browser says
     *
     * @throws PaymentException
     */
    public function verify(string $reference): VerifyResult;

    /**
     * Check a webhook's signature and return the payment reference it is about,
     * or null when the signature is wrong or the event is not a payment
     */
    public function webhookReference(Request $request): ?string;
}
