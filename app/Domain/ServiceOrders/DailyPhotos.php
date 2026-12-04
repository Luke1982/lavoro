<?php

namespace App\Domain\ServiceOrders;

use App\Domain\Planning\Clock;
use App\Enums\DailyPhotosEnforcement;
use App\Exceptions\Refusal;
use App\Models\Event;
use App\Models\GeneralSetting;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * How many photos a werkbon needs on every day it is planned, before the
 * monteurs on that day sign off on their times. Zero is no minimum.
 *
 * A day is any day with an appointment of the werkbon that was not cancelled,
 * however many appointments and monteurs it has. Every photo that arrives on
 * the werkbon, on either side, fills the oldest planned day that is still short
 * and not after the day it arrived. So photos forgotten on Monday can be added
 * on Wednesday and count for Monday; photos to spare on Monday do not count for
 * Tuesday. They count towards the minimums for closing as well
 * (ClosingMinimums), each on its own side.
 *
 * The administrator chooses who the missing photos hold back: everyone on the
 * appointment, or only the werkbon's lead (a werkbon without a lead then holds
 * back nobody). Whoever fills in times for a colleague is not held back.
 */
final class DailyPhotos
{
    public const MINIMUM_SETTING = 'serviceorder_daily_photos_minimum';

    public const ENFORCEMENT_SETTING = 'serviceorder_daily_photos_enforcement';

    public const MAX_MINIMUM = 50;

    public static function minimum(): int
    {
        return (int) GeneralSetting::get(self::MINIMUM_SETTING, 0);
    }

    public static function enforcement(): DailyPhotosEnforcement
    {
        return DailyPhotosEnforcement::tryFrom((string) GeneralSetting::get(self::ENFORCEMENT_SETTING))
            ?? DailyPhotosEnforcement::everyone;
    }

    public static function save(int $minimum, DailyPhotosEnforcement $enforcement): void
    {
        GeneralSetting::set(self::MINIMUM_SETTING, $minimum);
        GeneralSetting::set(self::ENFORCEMENT_SETTING, $enforcement->value);
    }

    /** @return array{minimum: int, enforcement: string} */
    public static function forSettings(): array
    {
        return ['minimum' => self::minimum(), 'enforcement' => self::enforcement()->value];
    }

    /**
     * What the werkbonnen of this appointment still miss for its day, one
     * sentence per werkbon that holds this monteur back from signing off.
     *
     * @return list<string>
     */
    public static function missingFor(Event $event, User $user): array
    {
        $minimum = self::minimum();

        if ($minimum === 0) {
            return [];
        }

        $day = Clock::toLocal($event->start);
        $lead_only = self::enforcement() === DailyPhotosEnforcement::lead;
        $missing = [];

        foreach ($event->serviceOrders as $service_order) {
            if ($lead_only && $service_order->lead()?->id !== $user->id) {
                continue;
            }

            $short = $minimum - (self::filledDays($service_order, $minimum)[$day->toDateString()] ?? 0);

            if ($short > 0) {
                $missing[] = $service_order->historyLabel() . ' mist voor ' . $day->format('d-m-Y') . ' nog '
                    . ($short === 1 ? '1 foto' : $short . " foto's") . '.';
            }
        }

        return $missing;
    }

    public static function refuseUnlessEnough(Event $event, User $user): void
    {
        $missing = self::missingFor($event, $user);

        if ($missing !== []) {
            throw new Refusal(implode(' ', $missing) . " Zet de foto's op de werkbon voordat je je tijden afrondt.");
        }
    }

    /**
     * How many photos each planned day of the werkbon has, by local date, as
     * the photos fill them in the order they arrived: each the oldest day that
     * is still short and not after its own.
     *
     * @return array<string, int>
     */
    private static function filledDays(ServiceOrder $service_order, int $minimum): array
    {
        $filled = $service_order->events()->notCancelled()->pluck('start')
            ->map(fn ($start) => Clock::toLocal($start)->toDateString())
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $day) => [$day => 0])
            ->all();

        $arrivals = DB::table('imageables')
            ->where('imageable_type', $service_order->getMorphClass())
            ->where('imageable_id', $service_order->getKey())
            ->whereNotNull('created_at')
            ->orderBy('created_at')
            ->pluck('created_at');

        foreach ($arrivals as $arrived_at) {
            $arrival_day = Clock::toLocal($arrived_at)->toDateString();
            $short_day = collect($filled)->search(fn (int $count, string $day) => $day <= $arrival_day && $count < $minimum);

            if ($short_day !== false) {
                $filled[$short_day]++;
            }
        }

        return $filled;
    }
}
