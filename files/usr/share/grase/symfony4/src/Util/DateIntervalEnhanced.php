<?php

namespace App\Util;

use DateInterval;
use DateTime;

/**
 * Class DateIntervalEnhanced
 * Taken from https://www.php.net/manual/es/dateinterval.format.php
 * This enhanced DateInterval allows us to shove a pure seconds value in, hit recalculate and get the seconds,
 * minutes, hours, days, months...
 *
 * @author  glavic@gmail.com
 */
class DateIntervalEnhanced extends DateInterval
{
    /**
     * Recalculate carry over points
     *
     * @return $this
     */
    public function recalculate()
    {
        $from = new DateTime();
        $to = clone $from;
        $to = $to->add($this);
        $diff = $from->diff($to);
        // Copy only the writable interval components; "days" is computed by
        // PHP and cannot be assigned on a subclass (dynamic property).
        foreach (['y', 'm', 'd', 'h', 'i', 's', 'f', 'invert'] as $k) {
            $this->$k = $diff->$k;
        }

        return $this;
    }
}
