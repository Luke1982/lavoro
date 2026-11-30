<?php

namespace App\Http\Controllers;

use App\Domain\Planning\TechnicianAvailability;
use App\Enums\ProjectStatuses;
use App\Http\Requests\EventReadRequest;
use App\Models\Customer;
use App\Models\Event;
use App\Models\EventType;
use App\Models\GeneralSetting;
use App\Models\LocationPing;
use App\Models\Project;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\UserPlanGroup;
use App\Models\UserRole;
use App\Services\ServiceOrderLocationResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;

class PlannerController extends Controller
{
    public function index(EventReadRequest $request, TechnicianAvailability $availability)
    {
        $user = Auth::user();

        $customer_count = Customer::count();

        $plan_groups = UserPlanGroup::orderBy('sort_order')
            ->orderBy('id')
            ->with('users:id')
            ->get()
            ->map(fn ($g) => [
                'id' => $g->id,
                'name' => $g->name,
                'color' => $g->color,
                'sort_order' => $g->sort_order,
                'user_ids' => $g->users->pluck('id')->toArray(),
            ]);

        return inertia('Planner/IndexPage', [
            'eventTypes' => EventType::all(),
            'eventStatusses' => Event::statusses(),
            'userRoles' => UserRole::orderBy('name')->get(['id', 'name', 'color']),
            'noPadding' => true,
            'allCustomers' => $customer_count <= 50
                ? Customer::orderBy('name')->get(['id', 'name'])
                : collect(),
            'customersUseAjax' => $customer_count > 50,
            'unplannedServiceOrders' => $this->withCardDetails(ServiceOrder::query())
                ->awaitingPlanning()
                ->visibleTo($user)
                ->orderByDesc('order_date')
                ->orderByDesc('id')
                ->get()
                ->each($this->resolveCity(...)),
            'projects' => Project::scheduled()
                ->active()
                ->visibleTo($user)
                ->with([
                    'customer:id,name',
                    'serviceOrders' => fn ($q) => $this->withCardDetails($q)
                        ->doesntHave('events')
                        ->visibleTo($user)
                        ->whereHas('project', fn ($pq) => $pq->openForPlanning())
                        ->orderBy('id'),
                ])
                ->orderBy('start_date')
                ->get()
                ->each(fn (Project $project) => $project->serviceOrders->each($this->resolveCity(...))),
            'projectStatuses' => ProjectStatuses::comboBoxArray(),
            'allUsers' => User::select('id', 'name')->get(),
            'plannableUsers' => User::where('plannable', true)
                ->select('id', 'name')
                ->with(['planGroups:id', 'unavailabilities'])
                ->orderBy('name')
                ->get()
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'avatar' => $u->avatar,
                    'plan_group_ids' => $u->planGroups->pluck('id')->toArray(),
                    'unavailabilities' => $u->unavailabilities->map(fn ($unav) => [
                        'type' => $unav->type,
                        'label' => $unav->label,
                        'date' => $unav->date?->toDateString(),
                        'end_date' => $unav->end_date?->toDateString(),
                        'day_of_week' => $unav->day_of_week,
                        'start_time' => $unav->start_time,
                        'end_time' => $unav->end_time,
                        'repeat' => $unav->repeat,
                        'reference_date' => $unav->reference_date?->toDateString(),
                    ])->values()->all(),
                ]),
            'allPlanUsers' => User::select('id', 'name', 'plannable')
                ->with('planGroups:id')
                ->orderBy('name')
                ->get()
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'avatar' => $u->avatar,
                    'plannable' => (bool) $u->plannable,
                    'plan_group_ids' => $u->planGroups->pluck('id')->toArray(),
                ]),
            'planGroups' => $plan_groups,
            'defaultPlannerMinutes' => $availability->defaultDurationMinutes(),
            'defaultLeadingColor' => GeneralSetting::get('planner_leading_color', 'event'),
            'allowOverrideUnavailability' => GeneralSetting::get('allow_override_unavailability', '0') === '1',
            'latestPings' => LocationPing::query()
                ->whereIn('id', function ($sub) {
                    $sub->selectRaw('MAX(id)')
                        ->from('location_pings')
                        ->where('recorded_at', '>=', now()->subHours(8))
                        ->groupBy('user_id');
                })
                ->with('user:id,name')
                ->get(['id', 'user_id', 'lat', 'lng', 'heading', 'recorded_at'])
                ->keyBy('user_id')
                ->map(fn ($p) => [
                    'lat' => $p->lat,
                    'lng' => $p->lng,
                    'heading' => $p->heading,
                    'recorded_at' => $p->recorded_at,
                    'user' => $p->user
                        ? ['id' => $p->user->id, 'name' => $p->user->name, 'avatar' => $p->user->avatar]
                        : null,
                ]),
        ]);
    }

    /**
     * What a werkbon card in the planner shows, in the list of unplanned werkbonnen
     * and under a project's bar alike: customer, place, stage and the tasks.
     */
    private function withCardDetails(Builder|Relation $query): Builder|Relation
    {
        return $query
            ->with([
                ...ServiceOrderLocationResolver::relations(),
                'serviceOrderStage',
                'taskInstances' => fn ($q) => $q->where('is_cancelled', false),
                'taskInstances.serviceOrderTask:id,title',
                'taskInstances.product:id,brand_id,model',
                'taskInstances.product.brand:id,name',
            ])
            ->withCount('events');
    }

    private function resolveCity(ServiceOrder $order): void
    {
        $order->setAttribute('resolved_city', ServiceOrderLocationResolver::city($order));
    }
}
