<?php

namespace App\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
class StrToTime extends Constraint
{
    /**
     * @return string
     */
    public function validatedBy(): string
    {
        return StrToTimeValidator::class;
    }
}
