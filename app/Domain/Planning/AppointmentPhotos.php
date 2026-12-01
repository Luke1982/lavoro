<?php

namespace App\Domain\Planning;

use App\Exceptions\Refusal;
use App\Models\Event;
use App\Models\GeneralSetting;
use App\Models\Image;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Collection;

/**
 * The photos a technician takes on their own part of an appointment, and how
 * many the administrator asks for before they sign off on their times. Counted
 * per technician: a colleague's photos on the same appointment do not make up
 * for missing ones. Zero is no minimum.
 *
 * The administrator can also switch them off. Then the times window has no
 * photos, a technician cannot put any on their appointment, and the minimum is
 * zero: switching off stores it as zero, so switching on again asks for none
 * until someone sets a number.
 *
 * The photos hang off the appointment with their uploader, and on a werkbon
 * they show among its own photos for the customer (ServiceOrder::customerImages).
 */
final class AppointmentPhotos
{
    public const ENABLED_SETTING = 'event_photos_enabled';

    public const MINIMUM_SETTING = 'event_min_photos_per_user';

    public const MAX_MINIMUM = 50;

    public static function enabled(): bool
    {
        return GeneralSetting::get(self::ENABLED_SETTING, '1') === '1';
    }

    public static function minimum(): int
    {
        return self::enabled() ? (int) GeneralSetting::get(self::MINIMUM_SETTING, 0) : 0;
    }

    public static function save(bool $enabled, int $minimum): void
    {
        GeneralSetting::set(self::ENABLED_SETTING, $enabled ? '1' : '0');
        GeneralSetting::set(self::MINIMUM_SETTING, $enabled ? $minimum : 0);
    }

    /** @return array{enabled: bool, minimum: int} */
    public static function forSettings(): array
    {
        return ['enabled' => self::enabled(), 'minimum' => self::minimum()];
    }

    /** @return MorphToMany<Image> */
    public static function takenBy(Event $event, User $user): MorphToMany
    {
        return $event->images()->where('images.user_id', $user->id);
    }

    /**
     * Refuses signing off a technician's own times on an appointment while they
     * have taken fewer photos on it than asked.
     */
    public static function refuseUnlessEnough(Event $event, User $user): void
    {
        $minimum = self::minimum();

        if ($minimum === 0) {
            return;
        }

        $taken = self::takenBy($event, $user)->count();

        if ($taken < $minimum) {
            throw new Refusal(
                ($minimum === 1 ? 'Maak minimaal 1 foto' : 'Maak minimaal ' . $minimum . " foto's")
                . ' bij deze afspraak voordat je je tijden afrondt; je hebt er ' . $taken . ' gemaakt.'
            );
        }
    }

    /**
     * What the times window shows of them: whether it has photos at all, the ones
     * this technician took here, and how many are asked for.
     *
     * @return array{photos_enabled: bool, images: Collection<int, Image>, minimum_photos: int}
     */
    public static function forTimesWindow(Event $event, User $user): array
    {
        $enabled = self::enabled();

        return [
            'photos_enabled' => $enabled,
            'images' => $enabled ? self::takenBy($event, $user)->orderBy('images.created_at')->get() : new Collection,
            'minimum_photos' => self::minimum(),
        ];
    }
}
