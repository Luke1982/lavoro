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
     * What the werkbonnen of this appointment still miss for its day, per
     * werkbon that holds this monteur back from signing off. As data: the phone
     * counts photos it has not sent yet against it while there is no internet.
     *
     * @return list<array{service_order_id: int, label: string, day: string, missing: int}>
     */
    public static function shortfallFor(Event $event, User $user): array
    {
        $minimum = self::minimum();

        if ($minimum === 0) {
            return [];
        }

        $day = Clock::toLocal($event->start)->toDateString();
        $lead_only = self::enforcement() === DailyPhotosEnforcement::lead;
        $shortfall = [];

        foreach ($event->serviceOrders as $service_order) {
            if ($lead_only && $service_order->lead()?->id !== $user->id) {
                continue;
            }

            $missing = $minimum - (self::countedDays($service_order)[$day] ?? 0);

            if ($missing > 0) {
                $shortfall[] = [
                    'service_order_id' => $service_order->id,
                    'label' => $service_order->historyLabel(),
                    'day' => $day,
                    'missing' => $missing,
                ];
            }
        }

        return $shortfall;
    }

    public static function refuseUnlessEnough(Event $event, User $user): void
    {
        $shortfall = self::shortfallFor($event, $user);

        if ($shortfall !== []) {
            $sentences = array_map(fn (array $short) => self::sentence($short), $shortfall);

            throw new Refusal(implode(' ', $sentences) . " Zet de foto's op de werkbon voordat je je tijden afrondt.");
        }
    }

    /** @param  array{label: string, day: string, missing: int}  $short */
    private static function sentence(array $short): string
    {
        return $short['label'] . ' mist voor ' . CarbonImmutable::parse($short['day'])->format('d-m-Y') . ' nog '
            . ($short['missing'] === 1 ? '1 foto' : $short['missing'] . " foto's") . '.';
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
