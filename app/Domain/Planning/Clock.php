<?php

namespace App\Domain\Planning;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidDateException;

/**
 * The one place that knows datetimes are stored in UTC and spoken in local time.
 *
 * config/app.php says so plainly — stored UTC, displayed Europe/Amsterdam — and
 * the planner honours it on the way in and out. The assistant did not, and the
 * damage was not limited to reading times back oddly:
 *
 *   - an appointment asked for at 08:00 was written as 08:00 UTC and appeared at
 *     10:00, which is what somebody noticed;
 *   - the diary was read back two hours early, so it announced times nobody had;
 *   - and availability compared appointments in UTC against working hours and days
 *     off recorded as plain wall-clock, so every free gap it worked out was two
 *     hours off the one on the screen.
 *
 * The last is the worst, because it looks right. A mechanic shown as free at
 * 08:00 is genuinely busy then, and nothing about the answer says so.
 */
final class Clock
{
    public static function zone(): string
    {
        return config('app.display_timezone', 'Europe/Amsterdam');
    }

    /** A stored moment, as the wall clock somebody reads it on. */
    public static function toLocal(mixed $stored): CarbonImmutable
    {
        return CarbonImmutable::parse($stored)->setTimezone(self::zone());
    }

    /**
     * A wall-clock time somebody said, JJJJ-MM-DD UU:MM with optional seconds,
     * as the moment to store, or nothing when it is not a time that exists on
     * the local clock.
     *
     * Only the captured parts are read, never the whole string: handed to the
     * parser, a trailing "Z", "+05:00" or "+2 days" is taken at its word and
     * moves the time. createSafe refuses 30 February and 02:30 on the night the
     * clocks go forward, where the plain parser moves both to a day or an hour
     * nobody named.
     */
    public static function fromLocal(?string $wall): ?CarbonImmutable
    {
        $pattern = '/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/';

        if ($wall === null || !preg_match($pattern, trim($wall), $parts)) {
            return null;
        }

        try {
            $moment = CarbonImmutable::createSafe(
                (int) $parts[1],
                (int) $parts[2],
                (int) $parts[3],
                (int) $parts[4],
                (int) $parts[5],
                (int) ($parts[6] ?? 0),
                self::zone(),
            );
        } catch (InvalidDateException) {
            return null;
        }

        return $moment->utc();
    }

    /**
     * A moment as the planner's screens send it and are sent it: the minute in
     * UTC, "2026-12-02 08:30". The browser turns its own clock into that, so
     * nothing here guesses which zone a bare time was meant in.
     */
    public static function fromMinute(string $minute): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d H:i', $minute, 'UTC');
    }

    /** The other way round: a moment as the minute in UTC the screens send. */
    public static function toMinute(mixed $moment): string
    {
        return CarbonImmutable::parse($moment)->utc()->format('Y-m-d H:i');
    }

    /** The start of a local day, as the moment to compare stored values against. */
    public static function startOfLocalDay(mixed $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day)->setTimezone(self::zone())->startOfDay()->utc();
    }

    /**
     * The date it is where the work happens.
     *
     * Not the same as the date in UTC: between midnight and two in the morning the
     * two disagree, and everything downstream is counted off this one. Told the
     * wrong day, the assistant plans "morgen" for what is actually today.
     */
    public static function today(): string
    {
        return self::toLocal(CarbonImmutable::now())->toDateString();
    }

    /** The same day as a date argument carries it: midnight UTC on the calendar date. */
    public static function todayAsDate(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', self::today());
    }

    /** Minutes since local midnight, which is the unit DaySegments works in. */
    public static function minutesIntoLocalDay(mixed $stored): int
    {
        $local = self::toLocal($stored);

        return $local->hour * 60 + $local->minute;
    }
}
