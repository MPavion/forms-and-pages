<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Working days in England and Wales: Monday to Friday, not bank holidays. Used for how long an invitation code lasts (Martin, 2026-12-21: 3 working days unless changed). The same list is in Martin's Leads.
 */
class WorkingDays
{
    /** England and Wales bank holidays, from https://www.gov.uk/bank-holidays.json (checked 2026-12-21). Add each new year. */
    public const BANK_HOLIDAYS = [
        '2026-01-01', '2026-04-03', '2026-04-06', '2026-05-04', '2026-05-25', '2026-08-31', '2026-12-25', '2026-12-28',
        '2027-01-01', '2027-03-26', '2027-03-29', '2027-05-03', '2027-05-31', '2027-08-30', '2027-12-27', '2027-12-28',
        '2028-01-03', '2028-04-14', '2028-04-17', '2028-05-01', '2028-05-29', '2028-08-28', '2028-12-25', '2028-12-26',
        '2029-01-01', '2029-03-30', '2029-04-02', '2029-05-07', '2029-05-28', '2029-08-27', '2029-12-25', '2029-12-26',
    ];

    public static function isWorkingDay(DateTimeInterface $day): bool
    {
        $d = CarbonImmutable::instance($day)->setTimezone('Europe/London');

        return ! $d->isWeekend() && ! in_array($d->toDateString(), self::BANK_HOLIDAYS, true);
    }

    /** The end (23:59:59 UK time) of the $days-th working day after $from. The day it starts does not count. */
    public static function endAfter(DateTimeInterface $from, int $days): CarbonImmutable
    {
        $d = CarbonImmutable::instance($from)->setTimezone('Europe/London')->startOfDay();
        $left = max(1, $days);
        while ($left > 0) {
            $d = $d->addDay();
            if (self::isWorkingDay($d)) {
                $left--;
            }
        }

        return $d->endOfDay();
    }
}
