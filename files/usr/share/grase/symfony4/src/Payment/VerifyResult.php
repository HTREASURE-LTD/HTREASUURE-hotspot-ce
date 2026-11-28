<?php

namespace App\Payment;

/**
 * What the provider says about a payment
 */
final class VerifyResult
{
    public const SUCCESS = 'success';
    public const FAILED = 'failed';
    public const PENDING = 'pending';

    public function __construct(
        public readonly string $status,
        public readonly int $amountKobo = 0,
        public readonly string $currency = '',
        public readonly ?string $providerRef = null,
        public readonly ?string $message = null,
    ) {
    }
}
