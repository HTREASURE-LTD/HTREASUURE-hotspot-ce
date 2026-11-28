<?php

namespace App\Payment;

/**
 * The provider could not be reached or refused the request. The message is for
 * the logs and admins, not for customers.
 */
class PaymentException extends \RuntimeException
{
}
