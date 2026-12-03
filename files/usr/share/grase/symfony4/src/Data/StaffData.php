<?php

namespace App\Data;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * An admin-interface login (Admin > Staff accounts)
 */
class StaffData
{
    public const ROLES = [
        'staff.role.cashier'    => 'ROLE_CASHIER',
        'staff.role.agent'      => 'ROLE_AGENT',
        'staff.role.viewer'     => 'ROLE_USER',
        'staff.role.admin'      => 'ROLE_ADMIN',
        'staff.role.superadmin' => 'ROLE_SUPERADMIN',
    ];

    #[Assert\NotBlank(groups: ['new'])]
    #[Assert\Regex(pattern: '/^[A-Za-z0-9._-]{3,50}$/', message: 'staff.username.invalid', groups: ['new'])]
    public ?string $username = null;

    #[Assert\NotBlank]
    #[Assert\Choice(choices: self::ROLES)]
    public ?string $role = 'ROLE_CASHIER';

    /** Required for a new account; on an existing one, empty keeps the password */
    #[Assert\NotBlank(groups: ['new'])]
    #[Assert\Length(min: 8, max: 4096, groups: ['new', 'Default'])]
    public ?string $password = null;
}
