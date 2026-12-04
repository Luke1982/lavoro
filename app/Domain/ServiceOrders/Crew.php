<?php

namespace App\Domain\ServiceOrders;

use App\Enums\EventStatusses;
use App\Models\Event;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The monteurs on a werkbon, each once: the ones on the werkbon itself and the
 * ones on any of its appointments that went or still go ahead. The same people
 * for whom ServiceOrder::assignedTo() counts it as theirs. Planning a werkbon
 * replaces its own list with the crew of the appointment just planned, so a
 * monteur who came on Monday and not on Tuesday is only still found through
 * Monday's appointment.
 *
 * One of them can carry the werkbon: the lead. A monteur who is the only one
 * on it becomes lead by themselves (LeadWithTheOnlyMonteur). Someone taken
 * off every appointment stays lead until another is chosen or comes alone,
 * and is shown as no longer planned instead of disappearing without anyone
 * deciding so.
 */
class Crew
{
    /** @return Collection<int, User> */
    public function of(ServiceOrder $service_order): Collection
    {
        return $this->query($service_order)->orderBy('name')->get(['id', 'name']);
    }

    /** The monteur when there is exactly one on the werkbon, else nobody. */
    public function onlyMember(ServiceOrder $service_order): ?User
    {
        $crew = $this->query($service_order)->limit(2)->get(['id', 'name']);

        return $crew->count() === 1 ? $crew->first() : null;
    }

    public function includes(ServiceOrder $service_order, int $user_id): bool
    {
        return $this->query($service_order)->whereKey($user_id)->exists();
    }

    /**
     * What the widget on the werkbon shows: every monteur once, with their
     * photo and whether they are still planned, and who the lead is.
     *
     * @return array{lead_id: ?int, members: array<int, array{id: int, name: string, avatar: ?string, planned: bool}>}
     */
    public function forWidget(ServiceOrder $service_order): array
    {
        $crew = $this->of($service_order);
        $lead = $service_order->lead();

        $members = $crew->map(fn (User $user) => $this->member($user, planned: true));

        if ($lead && !$crew->contains($lead)) {
            $members->push($this->member($lead, planned: false));
        }

        return [
            'lead_id' => $lead?->id,
            'members' => $members->all(),
        ];
    }

    /**
     * Who carries each of these werkbonnen, in two queries.
     *
     * @param  array<int, int>  $service_order_ids
     * @return array<int, array{id: int, name: string}> by werkbon id
     */
    public function leadsFor(array $service_order_ids): array
    {
        return ServiceOrder::with('leads:id,name')
            ->findMany($service_order_ids, ['id'])
            ->filter(fn (ServiceOrder $service_order) => $service_order->leads->isNotEmpty())
            ->mapWithKeys(fn (ServiceOrder $service_order) => [
                $service_order->id => $service_order->leads->first()->only(['id', 'name']),
            ])
            ->all();
    }

    /**
     * Who works which of these werkbonnen, each pair once. Not run, so a caller
     * can count it, narrow it or read it as a subquery.
     *
     * @param  iterable<int, int>  $order_ids
     */
    public function workersOn(iterable $order_ids): QueryBuilder
    {
        $order_ids = collect($order_ids)->all();

        $direct = DB::table('userables')
            ->where('userable_type', ServiceOrder::class)
            ->where('type', 'executing')
            ->whereIn('userable_id', $order_ids)
            ->select('user_id', 'userable_id as order_id');

        $through_appointments = DB::table('eventables')
            ->join('events', 'events.id', '=', 'eventables.event_id')
            ->join('userables', fn ($join) => $join
                ->on('userables.userable_id', '=', 'events.id')
                ->where('userables.userable_type', Event::class)
                ->where('userables.type', 'executing'))
            ->where('eventables.eventable_type', ServiceOrder::class)
            ->whereIn('eventables.eventable_id', $order_ids)
            ->where('events.status', '!=', EventStatusses::cancelled->value)
            ->whereNull('events.deleted_at')
            ->select('userables.user_id', 'eventables.eventable_id as order_id');

        return $direct->union($through_appointments);
    }

    private function query(ServiceOrder $service_order): Builder
    {
        return User::query()->whereIn(
            'users.id',
            DB::query()->fromSub($this->workersOn([$service_order->getKey()]), 'crew')->select('user_id')
        );
    }

    /** @return array{id: int, name: string, avatar: ?string, planned: bool} */
    private function member(User $user, bool $planned): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'avatar' => $user->avatar,
            'planned' => $planned,
        ];
    }
}
