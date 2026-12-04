<?php

namespace App\Domain\ServiceOrders;

use App\Domain\Planning\Clock;
use App\Enums\DailyPhotosEnforcement;
use App\Exceptions\Refusal;
use App\Models\Event;
use App\Models\GeneralSetting;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How many photos a werkbon needs on every day it is planned, before the
 * monteurs on that day sign off on their times. Zero is no minimum.
 *
 * A day is any day with an appointment of the werkbon that was not cancelled,
 * however many appointments and monteurs it has. A photo counts for the day it
 * arrived on the werkbon, on either side; whoever adds photos later for an
 * earlier day that is still short says per photo which day it is for, and the
 * photo is then recorded as arriving at the end of that day (arrivalOn). They
 * count towards the minimums for closing as well (ClosingMinimums), each on
 * its own side.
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

            $short = $minimum - (self::countedDays($service_order)[$day->toDateString()] ?? 0);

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
     * The planned days before today that are still short of photos, oldest
     * first, with how many each still misses: the days a photo added now can
     * be said to be for. Today is not among them, as a photo added today
     * counts for today by itself.
     *
     * @return list<array{date: string, missing: int}>
     */
    public static function shortDays(ServiceOrder $service_order): array
    {
        $minimum = self::minimum();

        if ($minimum === 0) {
            return [];
        }

        $counted = self::countedDays($service_order);

        return self::plannedDays($service_order)
            ->filter(fn (string $day) => $day < Clock::today())
            ->map(fn (string $day) => ['date' => $day, 'missing' => $minimum - ($counted[$day] ?? 0)])
            ->filter(fn (array $day) => $day['missing'] > 0)
            ->values()
            ->all();
    }

    /**
     * What the upload of a werkbon offers to choose from, and whether a photo
     * without a day counts for today.
     *
     * @return array{days: list<array{date: string, missing: int}>, today_planned: bool}
     */
    public static function forUpload(ServiceOrder $service_order): array
    {
        return [
            'days' => self::shortDays($service_order),
            'today_planned' => self::plannedDays($service_order)->contains(Clock::today()),
        ];
    }

    /** The moment a photo added later for an earlier day is recorded as arriving: the last of that day. */
    public static function arrivalOn(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, Clock::zone())->endOfDay()->utc();
    }

    /** @return Collection<int, string> */
    private static function plannedDays(ServiceOrder $service_order): Collection
    {
        return $service_order->events()->notCancelled()->pluck('start')
            ->map(fn ($start) => Clock::toLocal($start)->toDateString())
            ->unique()
            ->sort()
            ->values();
    }

    /**
     * How many photos arrived on the werkbon on each local date.
     *
     * @return array<string, int>
     */
    private static function countedDays(ServiceOrder $service_order): array
    {
        return DB::table('imageables')
            ->where('imageable_type', $service_order->getMorphClass())
            ->where('imageable_id', $service_order->getKey())
            ->whereNotNull('created_at')
            ->pluck('created_at')
            ->countBy(fn ($arrived_at) => Clock::toLocal($arrived_at)->toDateString())
            ->all();
    }
}
