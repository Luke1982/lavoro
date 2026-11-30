<?php

namespace App\Domain\Tray\Paste;

use App\Actions\Appointments\AppointmentAssignment;
use App\Actions\Appointments\CreateAppointmentAction;
use App\Actions\Appointments\NewAppointment;
use App\Domain\Planning\AppointmentCollisions;
use App\Domain\Planning\Clock;
use App\Domain\Planning\Collision;
use App\Domain\Planning\Placement;
use App\Exceptions\Refusal;
use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The spot on a technician's day where something off the bakje was dropped, and
 * what every kind of thing planned there shares: which werkbonnen it can go on,
 * and the afspraak that plans the werkbon.
 */
final class PlannerSlot
{
    public const NEW_ORDER = 'new';

    private const OPEN_ORDERS_OFFERED = 5;

    public function __construct(private readonly Paste $paste) {}

    public function technician(): User
    {
        return User::findOrFail($this->paste->target['user_id']);
    }

    /** "woensdag 18 november 09:00–10:00", on the clock the planner shows. */
    public function when(): string
    {
        $start = Clock::toLocal($this->paste->target['start'] . ' UTC')->locale('nl');
        $end = Clock::toLocal($this->paste->target['end'] . ' UTC');

        return $start->isoFormat('dddd D MMMM') . ' ' . $start->format('H:i') . '–' . $end->format('H:i');
    }

    public function subtitle(): string
    {
        return 'Bij ' . $this->technician()->name . ', ' . $this->when();
    }

    /**
     * What a new appointment for the technician on this spot would land on, for
     * the question to show before anything is planned.
     */
    public function collision(): ?Collision
    {
        return app(AppointmentCollisions::class)->check(
            $this->paste->user,
            Placement::at([$this->technician()->id], $this->moment('start'), $this->moment('end')),
        );
    }

    /** One end of the spot, "start" or "end", as the planner sent it. */
    public function moment(string $end): CarbonImmutable
    {
        return Clock::fromMinute($this->paste->target[$end]);
    }

    /**
     * A new werkbon for the customer, or one of their werkbonnen still open.
     *
     * @param  string  $contents  What the new werkbon holds: "met de storing erop".
     * @return array<int, Choice>
     */
    public function choices(Customer $customer, string $contents): array
    {
        return [
            new Choice(
                value: self::NEW_ORDER,
                label: 'Nieuwe werkbon',
                description: 'Voor ' . $customer->name . ', ' . $contents . '.',
                confirm: 'Werkbon maken en inplannen',
            ),
            ...$this->openOrderChoices($customer),
        ];
    }

    /**
     * The customer's werkbonnen that are still open, newest first, as choices.
     *
     * @return array<int, Choice>
     */
    public function openOrderChoices(Customer $customer): array
    {
        return ServiceOrder::visibleTo($this->paste->user)
            ->where('customer_id', $customer->id)
            ->whereDoesntHave('serviceOrderStage', fn ($query) => $query->closesOrder())
            ->withCount('events')
            ->latest('id')
            ->limit(self::OPEN_ORDERS_OFFERED)
            ->get()
            ->map(fn (ServiceOrder $order) => $this->orderChoice($order))
            ->all();
    }

    /**
     * A werkbon to plan. Offered either as one of the customer's open ones, with
     * events_count loaded, or because it already holds what was dropped, which
     * $already then says.
     */
    public function orderChoice(ServiceOrder $order, ?string $already = null): Choice
    {
        if ($order->is_closed) {
            throw new Refusal('Werkbon ' . $order->number . ' is al afgesloten.');
        }

        $state = match (true) {
            $already !== null => $already,
            $order->events_count > 0 => 'Al eerder ingepland.',
            default => 'Nog niet ingepland.',
        };

        return new Choice(
            value: 'serviceorder:' . $order->id,
            label: ($already !== null ? 'Werkbon ' : 'Bij open werkbon ') . $order->number,
            description: $this->about($order) . '. ' . $state,
            confirm: $already !== null ? 'Inplannen' : 'Toevoegen en inplannen',
        );
    }

    /** What the werkbon is for, short enough to read in a choice. */
    private function about(ServiceOrder $order): string
    {
        return rtrim(mb_strimwidth($order->description ?: 'Zonder omschrijving', 0, 80, '…'), '.');
    }

    /**
     * The werkbon an answer names. Only ever one that was offered: the bakje
     * checked the answer against the question before it got here.
     */
    public function order(string $answer): ServiceOrder
    {
        return ServiceOrder::findOrFail((int) Str::after($answer, 'serviceorder:'));
    }

    /**
     * Plans each werkbon on the spot where it was dropped, through the planner's
     * own action: "Werkbon 0042 ingepland bij Bas, …" or "Werkbonnen 0042 en
     * 0043 ingepland bij Bas, …".
     */
    public function plan(ServiceOrder ...$orders): PasteResult
    {
        $technician = $this->technician();

        foreach ($orders as $order) {
            app(CreateAppointmentAction::class)->execute(new NewAppointment(
                attributes: [
                    'name' => mb_strimwidth($order->description ?: 'Werkbon ' . $order->number, 0, 255, '…'),
                    'description' => $order->description ?? '',
                    'event_type_id' => (int) $this->paste->target['event_type_id'],
                    'status' => 'Gepland',
                    'start' => $this->paste->target['start'],
                    'end' => $this->paste->target['end'],
                ],
                eventable_type: '\\' . ServiceOrder::class,
                eventable_id: $order->id,
                assignment: new AppointmentAssignment(user_ids: [$technician->id]),
            ));
        }

        $numbers = collect($orders)->pluck('number');

        return new PasteResult(
            ($numbers->count() === 1 ? 'Werkbon ' : 'Werkbonnen ') . $numbers->join(', ', ' en ')
                . ' ingepland bij ' . $technician->name . ', ' . $this->when() . '.',
            created: ['service_order_ids' => collect($orders)->pluck('id')->all()],
        );
    }
}
