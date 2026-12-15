<?php

namespace App\Services;

use App\Models\Event;
use App\Support\AddressFormatter;
use Illuminate\Database\Eloquent\Model;

/**
 * The single definition of "where does this appointment happen".
 *
 * Every consumer (Google Calendar payload, planner export, planner UI) resolves
 * through here so the escalation order can never drift between them:
 *
 *   1. the appointment's own linked location   (most specific: picked for this visit)
 *   2. the werkbon's linked location           (still an explicit link)
 *   3. the appointment's free-text location    (a snapshot)
 *   4. the werkbon's free-text location
 *   5. the project's location: the customer location picked for it, else its free text
 *   6. the customer's own address
 *
 * Explicit links always beat free text. Rungs 2, 4 and 5 are the werkbon's own
 * ladder, ServiceOrder::locationWithSource(), asked rather than copied, so the
 * werkbon screen and the planner can never disagree about where a werkbon is.
 */
class EventLocationResolver
{
    /**
     * Every relation resolve() walks. Spread into with()/load() so the escalation
     * can't N+1, and so a new branch below only needs its relation adding here.
     * The prefix roots the paths somewhere other than the event itself ('events.').
     *
     * Both linkedLocation hops are missing on purpose: Event::$with and
     * ServiceOrder::$with already load them. Project is left unconstrained so it
     * survives being merged with a caller's own column-constrained with().
     */
    public static function relations(string $prefix = ''): array
    {
        return array_map(fn ($relation) => $prefix . $relation, [
            'serviceOrders.customer',
            'serviceOrders.project',
            'serviceOrders.project.linkedLocation',
            'customers',
        ]);
    }

    public function resolve(Event $event): ?string
    {
        return $this->resolveWithSource($event)['address'];
    }

    /**
     * The address together with the rung it came from, so a screen can say why
     * the monteur is sent there: 'event_location', 'location', 'event_text',
     * 'execution_location', 'project' or 'customer'.
     *
     * An address typed on the appointment that merely copies the inherited one
     * (the planner prefills and saves it back verbatim) reports the rung it was
     * copied from: that is the real reason the address is what it is.
     *
     * @return array{address: ?string, source: ?string}
     */
    public function resolveWithSource(Event $event): array
    {
        if ($event->location_id) {
            return $this->rung($event->linkedLocation?->addressLine(), 'event_location');
        }

        $inherited = $this->inheritedWithSource($event);

        if ($inherited['source'] === 'location' || empty($event->location)) {
            return $inherited;
        }

        return [
            'address' => $event->location,
            'source' => $this->deviatesFromInherited($event) ? 'event_text' : $inherited['source'],
        ];
    }

    /**
     * Waar de speld hoort te staan: dezelfde escalatie als resolve(), maar dan
     * het eerste model op die ladder dat ook coördinaten draagt.
     *
     * Alleen een gekoppelde locatie en de klant hebben lat/lon; de sporten met
     * vrije tekst ertussen hebben die niet. Landt de escalatie op zo'n sport,
     * dan komt er geen speld — doorschuiven naar de klant zou hem neerzetten op
     * precies het adres dat die vrije tekst overruled.
     *
     * Op één plek is dat te streng: de planner vult het tekstveld van een
     * afspraak voor met het afgeleide adres en slaat het onveranderd terug op,
     * dus een gevulde regel is meestal een kopie en geen afwijking. Alleen een
     * regel die er echt anders uitziet houdt de afspraak van de kaart.
     */
    public function coordinates(Event $event): ?Model
    {
        if ($event->location_id) {
            return $this->withCoordinates($event->linkedLocation);
        }

        $order = $event->serviceOrders->first();

        return $this->withCoordinates(match ($this->resolveWithSource($event)['source']) {
            'location' => $order?->linkedLocation,
            'project' => $order?->project?->linkedLocation,
            'customer' => $event->primaryCustomer(),
            default => null,
        });
    }

    private function withCoordinates(?Model $place): ?Model
    {
        return $place && $place->lat !== null && $place->lon !== null ? $place : null;
    }

    /**
     * The same escalation with the appointment's own two rungs taken out: where
     * this appointment would happen if nobody had given it an address of its own.
     */
    public function inherited(Event $event): ?string
    {
        return $this->inheritedWithSource($event)['address'];
    }

    /**
     * @return array{address: ?string, source: ?string}
     */
    private function inheritedWithSource(Event $event): array
    {
        $place = $event->serviceOrders->first()?->loadMissing('project')->locationWithSource();

        return filled($place['address'] ?? null)
            ? $place
            : $this->rung($this->customerAddress($event), 'customer');
    }

    /**
     * @return array{address: ?string, source: ?string}
     */
    private function rung(?string $address, string $source): array
    {
        return ['address' => $address, 'source' => $address ? $source : null];
    }

    /**
     * Whether this appointment carries an address that the escalation would not
     * have produced by itself — a one-off, entered for this visit only.
     *
     * A filled `location` column is not enough to say that: the planner dialog
     * prefills its input with the resolved address and saves it back verbatim,
     * so an appointment can own a copy of the very address it inherits. Only a
     * value that actually differs deviates.
     */
    public function deviatesFromInherited(Event $event): bool
    {
        $own = $event->resolved_location;

        return !empty($own) && !AddressFormatter::same($own, $this->inherited($event));
    }

    /**
     * Whether the appointment holds a place of its own that is not where its
     * werkbon says the work is. Narrower than deviatesFromInherited(): only a
     * werkbon that names a place counts (its own location, its free text or its
     * project's), never the customer's address it would fall back to. Two
     * picked locations differ by which location they are, anything else by its
     * address.
     */
    public function differsFromServiceOrder(Event $event): bool
    {
        $own = $event->resolved_location;
        $place = $this->serviceOrderPlace($event);

        if (empty($own) || $place === null) {
            return false;
        }

        if ($event->location_id && $place['location_id']) {
            return (int) $event->location_id !== (int) $place['location_id'];
        }

        return !AddressFormatter::same($own, $place['address']);
    }

    /**
     * Where the appointment's werkbon says the work is, or null when it has no
     * werkbon or the werkbon names no place: see ServiceOrder::place().
     *
     * @return array{location_id: ?int, name: string, address: string, source: string}|null
     */
    public function serviceOrderPlace(Event $event): ?array
    {
        return $event->serviceOrders->first()?->place();
    }

    private function customerAddress(Event $event): ?string
    {
        $customer = $event->primaryCustomer();

        if (!$customer) {
            return null;
        }

        return AddressFormatter::format($customer->address, $customer->postal_code, $customer->city);
    }
}
