<?php

namespace App\Http\Controllers;

use App\Domain\Dashboard\DashboardWidgets;
use App\Http\Requests\DashboardReadRequest;
use App\Jobs\GeocodeMissingCoordinatesJob;
use App\Models\DashboardLayout;
use App\Models\User;
use App\Services\DashboardMetrics;

class DashboardController extends Controller
{
    /**
     * Only the tiles on this person's dashboard are gathered, and only tiles they
     * may see can be on it — the permission and the layout decide the work, not
     * just the rendering.
     *
     * Every block is a closure: when a tile is put on from the library, the page
     * asks again for that one block alone, and the others are not counted twice.
     */
    public function __invoke(DashboardReadRequest $request, DashboardWidgets $widgets)
    {
        /** @var User $user */
        $user = $request->user();

        $metrics = new DashboardMetrics($user, $request->validated()['period'] ?? null);

        $tiles = $widgets->layoutFor($user);
        $kpis = DashboardWidgets::kpiKeys($tiles);
        $placed = array_flip(array_column($tiles, 'key'));
        $shows = fn (string $key) => isset($placed[$key]);

        return inertia('Index/DashBoard', [
            'period' => $metrics->period(),
            'periodOptions' => DashboardMetrics::periodOptions(),
            'tiles' => $tiles,
            'library' => $widgets->libraryFor($user),
            'columns' => DashboardWidgets::COLUMNS,
            'maxHeight' => DashboardWidgets::MAX_HEIGHT,
            'kpis' => fn () => $kpis !== [] ? $metrics->kpis($kpis) : null,
            'openOrders' => fn () => $shows('open_orders') ? $metrics->openOrdersByStage() : null,
            'mapPoints' => fn () => $shows('planned_map') ? $this->plannedMap($metrics) : null,
            'agenda' => fn () => $shows('agenda') ? $metrics->agenda() : null,
            'upcomingInspections' => fn () => $shows('upcoming_inspections') ? $metrics->upcomingInspections() : null,
            'recentOrders' => fn () => $shows('recent_orders') ? $metrics->recentOrders() : null,
            'openTickets' => fn () => $shows('open_tickets') ? $metrics->openTickets() : null,
            'serviceMap' => fn () => $shows('service_map')
                ? $metrics->serviceMap(
                    inspections: $user->can('seeWidget', [DashboardLayout::class, 'upcoming_inspections']),
                    tickets: $user->can('seeWidget', [DashboardLayout::class, 'open_tickets']),
                )
                : null,
        ]);
    }

    /**
     * Kwam de kaart adressen tegen die het niet kon plaatsen, dan gaat het
     * opzoeken naar de wachtrij. Tijdens het tekenen van de pagina kan dat
     * niet — Nominatim staat één vraag per seconde toe — maar erom vragen
     * kan wel, en dan staan ze er de volgende keer op. Anders zou de kaart
     * pas bijtrekken als iemand aan het commando denkt.
     */
    private function plannedMap(DashboardMetrics $metrics): array
    {
        $map = $metrics->plannedOnMap();

        if ($map['unplaced'] > 0) {
            GeocodeMissingCoordinatesJob::request();
        }

        return $map;
    }
}
