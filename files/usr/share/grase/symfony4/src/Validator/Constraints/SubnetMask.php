<?php

namespace App\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
class SubnetMask extends Constraint
{
    public $message = 'The netmask {{ netmask }} is invalid.';
    public $messageCidrOutOfRange = 'The netmask {{ netmask }} is too large or small.';
}
