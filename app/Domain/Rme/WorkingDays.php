<?php

namespace App\Domain\Rme;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * RME's working days: Monday to Friday, without the days the register is closed
 * (Nieuwjaarsdag, both Easter days, Koningsdag, Hemelvaartsdag, both Pentecost days
 * and both Christmas days). A keuring has to be in RME within ten of them, and the
 * daily exchange only runs on one, because the RDW does not answer on the others.
 */
final class WorkingDays
{
    public const DEADLINE = 10;

    public static function isWorkingDay(CarbonInterface $day): bool
    {
        return !$day->isWeekend() && !self::isHoliday($day);
    }

    /** The last day a keuring done on $inspected_on may reach RME. */
    public static function deadlineFor(CarbonInterface $inspected_on): CarbonImmutable
    {
        $day = CarbonImmutable::parse($inspected_on)->startOfDay();
        $counted = 0;

        while ($counted < self::DEADLINE) {
            $day = $day->addDay();

            if (self::isWorkingDay($day)) {
                $counted++;
            }
        }

        return $day;
    }

    public static function isHoliday(CarbonInterface $day): bool
    {
        $easter = self::easterSunday($day->year);
        $fixed = ['01-01', '04-27', '12-25', '12-26'];
        $moving = [0, 1, 39, 49, 50];

        if (in_array($day->format('m-d'), $fixed, true)) {
            return true;
        }

        foreach ($moving as $offset) {
            if ($easter->addDays($offset)->isSameDay($day)) {
                return true;
            }
        }

        return false;
    }

    /** Easter Sunday by the Gregorian computus, without needing the calendar extension. */
    private static function easterSunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day);
    }
}
