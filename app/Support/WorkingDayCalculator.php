<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

class WorkingDayCalculator
{
    public static function add(Carbon $date, int $days): Carbon
    {
        if ($days < 0) {
            throw new InvalidArgumentException('Working-day offsets must not be negative.');
        }

        $holidays = config('concern_sla.philippine_holidays', []);
        $added = 0;
        while ($added < $days) {
            $date->addDay();
            if (! $date->isWeekend() && ! in_array($date->toDateString(), $holidays, true)) {
                $added++;
            }
        }

        return $date;
    }
}
