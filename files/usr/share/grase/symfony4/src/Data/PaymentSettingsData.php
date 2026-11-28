<?php

namespace App\Data;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Settings > Payments. Keys are write-only: an empty field keeps the saved key.
 */
class PaymentSettingsData
{
    public bool $enabled = false;

    #[Assert\Regex(pattern: '/^sk_(test|live)_[A-Za-z0-9]{20,}$/', message: 'grase.form.payments.paystack-secret.invalid')]
    public ?string $paystackSecret = null;

    public bool $removePaystack = false;

    #[Assert\Regex(pattern: '/^FLWSECK(_TEST)?-[A-Za-z0-9]{20,}-X$/', message: 'grase.form.payments.flutterwave-secret.invalid')]
    public ?string $flutterwaveSecret = null;

    #[Assert\Length(min: 8, max: 100)]
    public ?string $flutterwaveHash = null;

    public bool $removeFlutterwave = false;
}
