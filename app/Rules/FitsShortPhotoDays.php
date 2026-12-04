<?php

namespace App\Rules;

use App\Domain\ServiceOrders\DailyPhotos;
use App\Models\ServiceOrder;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The days new photos of a werkbon are said to be for, by the index of their
 * photo: each one a planned day that is still short (DailyPhotos::shortDays),
 * and no day given more photos than it still misses. A photo without a day
 * counts for today, wherever it goes; a day that is not a date is left to
 * the rule on each of them.
 */
class FitsShortPhotoDays implements ValidationRule
{
    public function __construct(private ?ServiceOrder $service_order) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $chosen = collect(is_array($value) ? $value : [])
            ->filter(fn (mixed $day) => is_string($day) && CarbonImmutable::hasFormat($day, 'Y-m-d'))
            ->countBy();

        if ($chosen->isEmpty()) {
            return;
        }

        $missing = collect($this->service_order === null ? [] : DailyPhotos::shortDays($this->service_order))
            ->pluck('missing', 'date');

        foreach ($chosen as $day => $count) {
            $still_missing = $missing[$day] ?? 0;

            if ($count > $still_missing) {
                $fail(self::refusal((string) $day, $still_missing));

                return;
            }
        }
    }

    private static function refusal(string $day, int $still_missing): string
    {
        $date = CarbonImmutable::parse($day)->format('d-m-Y');

        return match ($still_missing) {
            0 => 'Voor ' . $date . " zijn geen foto's meer nodig.",
            1 => 'Voor ' . $date . ' is nog maar 1 foto nodig.',
            default => 'Voor ' . $date . ' zijn nog maar ' . $still_missing . " foto's nodig.",
        };
    }
}
