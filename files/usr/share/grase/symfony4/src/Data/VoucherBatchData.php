<?php

namespace App\Data;

use App\Entity\Radius\Group;
use App\Util\VoucherService;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Form data for Vouchers > New batch
 */
class VoucherBatchData
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $name = null;

    #[Assert\NotNull]
    public ?Group $group = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: VoucherService::MAX_PER_BATCH)]
    public ?int $quantity = 20;

    #[Assert\Regex(pattern: '/^[a-zA-Z0-9]{0,10}$/', message: 'Letters and digits only, up to 10')]
    public ?string $prefix = null;

    #[Assert\Range(min: 4, max: 12)]
    public int $usernameLength = 6;

    #[Assert\Range(min: 4, max: 16)]
    public int $passwordLength = 6;

    /** Price per voucher in naira (optional; for the sales summary) */
    #[Assert\Range(min: 0, max: 1000000)]
    public ?float $price = null;
}
