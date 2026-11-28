<?php

namespace App\Data;

use App\Entity\Radius\Group;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A plan customers can buy on the portal (Payments > Plans)
 */
class PaymentPlanData
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $name = null;

    #[Assert\Length(max: 255)]
    public ?string $description = null;

    /** Price in naira; stored in kobo */
    #[Assert\NotNull]
    #[Assert\Range(min: 50, max: 1000000)]
    public ?float $price = null;

    #[Assert\NotNull]
    public ?Group $group = null;

    public bool $active = true;

    #[Assert\Range(min: 0, max: 999)]
    public int $sortOrder = 0;
}
