<?php

namespace App\Domain\Faults;

use App\Enums\ServiceJobOutcomes;
use App\Models\GeneralSetting;

/**
 * Which outcomes a keuring cannot get while a reading is outside its maximum
 * fault, set under Instellingen > Periodieke controles. On by default for Goedkeur only;
 * Afkeur and Nog geen uitkomst can never be blocked. Switched off, a fault is
 * only shown, never in the way.
 */
final class FaultBlocking
{
    public const ENABLED_SETTING = 'fault_blocking_enabled';

    public const OUTCOMES_SETTING = 'fault_blocked_outcomes';

    /** @return array<int, ServiceJobOutcomes> */
    public static function blockable(): array
    {
        return [ServiceJobOutcomes::goedkeur, ServiceJobOutcomes::reparatie, ServiceJobOutcomes::tijdelijk_goedkeur];
    }

    public static function enabled(): bool
    {
        return GeneralSetting::get(self::ENABLED_SETTING, '1') === '1';
    }

    /** @return array<int, string> case names */
    public static function outcomes(): array
    {
        $stored = (string) GeneralSetting::get(self::OUTCOMES_SETTING, ServiceJobOutcomes::goedkeur->name);
        $names = array_map(fn (ServiceJobOutcomes $outcome) => $outcome->name, self::blockable());

        return array_values(array_intersect($names, array_filter(explode(',', $stored))));
    }

    /** Whether this outcome, by its Dutch value as a keuring stores it, is held back by a fault. */
    public static function blocks(?string $outcome_value): bool
    {
        if (!self::enabled() || $outcome_value === null) {
            return false;
        }

        return in_array(ServiceJobOutcomes::tryFrom($outcome_value)?->name, self::outcomes(), true);
    }

    /** @param  array<int, string>  $outcomes  case names */
    public static function save(bool $enabled, array $outcomes): void
    {
        GeneralSetting::set(self::ENABLED_SETTING, $enabled ? '1' : '0');
        GeneralSetting::set(self::OUTCOMES_SETTING, implode(',', $outcomes));
    }

    /** @return array{enabled: bool, outcomes: array<int, string>, options: array<int, array{id: string, name: string}>} */
    public static function forSettings(): array
    {
        return [
            'enabled' => self::enabled(),
            'outcomes' => self::outcomes(),
            'options' => array_map(fn (ServiceJobOutcomes $outcome) => ['id' => $outcome->name, 'name' => $outcome->value], self::blockable()),
        ];
    }

    /** "Goedkeur, Tijdelijke goedkeur": the stored case names as a person reads them. */
    public static function describe(string $stored): string
    {
        return collect(explode(',', $stored))
            ->map(fn (string $name) => ServiceJobOutcomes::tryFromName($name)?->value)
            ->filter()
            ->implode(', ');
    }

    /** @return array<int, string> the Dutch values a keuring with faults cannot get now */
    public static function blockedValues(): array
    {
        if (!self::enabled()) {
            return [];
        }

        return array_map(fn (string $name) => ServiceJobOutcomes::tryFromName($name)->value, self::outcomes());
    }
}
