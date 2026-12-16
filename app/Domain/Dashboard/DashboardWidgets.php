<?php

namespace App\Domain\Dashboard;

use App\Models\DashboardLayout;
use App\Models\User;
use App\Services\DashboardMetrics;

/**
 * Every tile the dashboard can hold, and where each person keeps theirs.
 *
 * The grid is COLUMNS wide: thirty divides into the five teltegels side by side
 * as well as into two or three blocks, so the standard layout needs no uneven
 * leftovers. A height counts rows of a fixed pixel height on the screen.
 *
 * `prop` names the page prop that carries a tile's data. The teltegels share
 * one: they are counted together, and only the ones on the dashboard are.
 */
final class DashboardWidgets
{
    public const COLUMNS = 30;

    public const MAX_ROW = 400;

    public const MAX_HEIGHT = 30;

    public const WIDGETS = [
        'kpi.orders_created' => [
            'title' => 'Nieuwe werkbonnen',
            'description' => 'Aangemaakte werkbonnen in de periode, met een staafje per dag.',
            'prop' => 'kpis',
            'size' => [6, 5],
            'min' => [4, 4],
        ],
        'kpi.planned_hours' => [
            'title' => 'Geplande uren',
            'description' => 'Uren aan afspraken in de periode.',
            'prop' => 'kpis',
            'size' => [6, 5],
            'min' => [4, 4],
        ],
        'kpi.open_tickets' => [
            'title' => 'Storingen open',
            'description' => 'Hoeveel storingen er aan het eind van elke dag openstonden.',
            'prop' => 'kpis',
            'size' => [6, 5],
            'min' => [4, 4],
        ],
        'kpi.orders_closed' => [
            'title' => 'Werkbonnen afgerond',
            'description' => 'Gesloten werkbonnen in de periode.',
            'prop' => 'kpis',
            'size' => [6, 5],
            'min' => [4, 4],
        ],
        'kpi.tickets_within_week' => [
            'title' => 'Storingen binnen een week opgelost',
            'description' => 'Welk deel van de gesloten storingen binnen een week klaar was.',
            'prop' => 'kpis',
            'size' => [6, 5],
            'min' => [4, 4],
        ],
        'open_orders' => [
            'title' => 'Werkbonnen overzicht',
            'description' => 'Alle openstaande werkbonnen, verdeeld over hun fase.',
            'prop' => 'openOrders',
            'size' => [12, 7],
            'min' => [8, 5],
        ],
        'planned_map' => [
            'title' => 'Werkbonnen op locatie',
            'description' => 'Een kaart van de werkbonnen die in de periode ingepland staan.',
            'prop' => 'mapPoints',
            'size' => [9, 7],
            'min' => [6, 5],
        ],
        'agenda' => [
            'title' => 'Agenda (vandaag)',
            'description' => 'De afspraken van vandaag.',
            'prop' => 'agenda',
            'size' => [9, 7],
            'min' => [6, 4],
        ],
        'upcoming_inspections' => [
            'title' => 'Aankomende keuringen',
            'description' => 'De machines waarvan de keuring het eerst aan de beurt is.',
            'prop' => 'upcomingInspections',
            'size' => [10, 6],
            'min' => [6, 4],
        ],
        'recent_orders' => [
            'title' => 'Recente werkbonnen',
            'description' => 'De laatst gewijzigde werkbonnen.',
            'prop' => 'recentOrders',
            'size' => [10, 6],
            'min' => [6, 4],
        ],
        'open_tickets' => [
            'title' => 'Actieve storingen',
            'description' => 'De nieuwste storingen die nog openstaan.',
            'prop' => 'openTickets',
            'size' => [10, 6],
            'min' => [6, 4],
        ],
        'service_map' => [
            'title' => 'Keuringen en storingen op de kaart',
            'description' => 'Machines die binnen ' . DashboardMetrics::SERVICE_MAP_DAYS . ' dagen gekeurd moeten worden of al te laat zijn, en de open storingen, per adres.',
            'prop' => 'serviceMap',
            'size' => [30, 9],
            'min' => [8, 5],
        ],
    ];

    /**
     * The standard dashboard, row by row. A row loses the tiles somebody may
     * not see and the rest share out its width, so a missing block leaves no
     * hole beside the ones that remain.
     */
    private const STANDARD_ROWS = [
        ['kpi.orders_created', 'kpi.planned_hours', 'kpi.open_tickets', 'kpi.orders_closed', 'kpi.tickets_within_week'],
        ['open_orders', 'planned_map', 'agenda'],
        ['upcoming_inspections', 'recent_orders', 'open_tickets'],
        ['service_map'],
    ];

    /** @return array<int, string> */
    public function availableKeys(User $user): array
    {
        return array_values(array_filter(
            array_keys(self::WIDGETS),
            fn (string $key) => $user->can('seeWidget', [DashboardLayout::class, $key]),
        ));
    }

    /**
     * What the library offers this person: every tile they may place, whether
     * it is on the dashboard now or not.
     *
     * @return array<int, array<string, mixed>>
     */
    public function libraryFor(User $user): array
    {
        return array_map(fn (string $key) => [
            'key' => $key,
            'title' => self::WIDGETS[$key]['title'],
            'description' => self::WIDGETS[$key]['description'],
            'prop' => self::WIDGETS[$key]['prop'],
            'w' => self::WIDGETS[$key]['size'][0],
            'h' => self::WIDGETS[$key]['size'][1],
            'min_w' => self::WIDGETS[$key]['min'][0],
            'min_h' => self::WIDGETS[$key]['min'][1],
        ], $this->availableKeys($user));
    }

    /**
     * The tiles as this person placed them, or the standard layout when they
     * never did. A tile they have since lost the right to see is left out here,
     * but stays stored (see store()): given back the right, they find it where
     * they left it.
     *
     * @return array<int, array{key: string, x: int, y: int, w: int, h: int}>
     */
    public function layoutFor(User $user): array
    {
        $stored = $this->storedFor($user);

        if ($stored === null) {
            return $this->standardLayout($user);
        }

        $available = array_flip($this->availableKeys($user));

        return array_values(array_filter($stored, fn (array $tile) => isset($available[$tile['key']])));
    }

    /**
     * Keeps the layout as the screen sent it, plus the tiles the screen never
     * showed because this person may not see them now. Those keep their place;
     * should it be taken by then, the screen moves them out of the way.
     *
     * @param  array<int, array{key: string, x: int, y: int, w: int, h: int}>  $tiles
     */
    public function store(User $user, array $tiles): void
    {
        $available = array_flip($this->availableKeys($user));
        $out_of_sight = array_filter($this->storedFor($user) ?? [], fn (array $tile) => !isset($available[$tile['key']]));

        DashboardLayout::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['tiles' => [...$tiles, ...array_values($out_of_sight)]],
        );
    }

    /** Back to the standard layout, the tiles out of sight included. */
    public function forget(User $user): void
    {
        DashboardLayout::query()->where('user_id', $user->id)->delete();
    }

    /** @return array<int, array{key: string, x: int, y: int, w: int, h: int}>|null */
    private function storedFor(User $user): ?array
    {
        return DashboardLayout::query()->where('user_id', $user->id)->first()?->tiles;
    }

    /** @return array<int, array{key: string, x: int, y: int, w: int, h: int}> */
    public function standardLayout(User $user): array
    {
        $available = array_flip($this->availableKeys($user));
        $tiles = [];
        $y = 0;

        foreach (self::STANDARD_ROWS as $row) {
            $keys = array_values(array_filter($row, fn (string $key) => isset($available[$key])));

            if ($keys === []) {
                continue;
            }

            $wanted = array_sum(array_map(fn (string $key) => self::WIDGETS[$key]['size'][0], $keys));
            $x = 0;
            $height = 0;

            foreach ($keys as $index => $key) {
                [$w, $h] = self::WIDGETS[$key]['size'];

                $width = $index === array_key_last($keys)
                    ? self::COLUMNS - $x
                    : (int) floor($w * self::COLUMNS / $wanted);

                $tiles[] = ['key' => $key, 'x' => $x, 'y' => $y, 'w' => $width, 'h' => $h];

                $x += $width;
                $height = max($height, $h);
            }

            $y += $height;
        }

        return $tiles;
    }

    /** @return array<int, string> the teltegels on this layout, by the key DashboardMetrics knows them by */
    public static function kpiKeys(array $tiles): array
    {
        return array_values(array_map(
            fn (array $tile) => substr($tile['key'], 4),
            array_filter($tiles, fn (array $tile) => str_starts_with($tile['key'], 'kpi.')),
        ));
    }
}
