<?php

namespace App\Http\Controllers;

use App\Actions\Tickets\CreateTicketAction;
use App\Actions\Tickets\NewTicket;
use App\Actions\UpdateInBulk;
use App\Domain\ServiceOrders\MaterialPickerOptions;
use App\Enums\TicketPriorities;
use App\Enums\TicketStatusses;
use App\Http\Requests\TicketBulkUpdateRequest;
use App\Http\Requests\TicketCreateRequest;
use App\Http\Requests\TicketDestroyRequest;
use App\Http\Requests\TicketListRequest;
use App\Http\Requests\TicketReadRequest;
use App\Http\Requests\TicketUpdateRequest;
use App\Models\Asset;
use App\Models\AssistantFilter;
use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\GeneralSetting;
use App\Models\MaintenanceContract;
use App\Models\NotificationSubscription;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserRole;
use App\Services\RoutePlanner;
use App\Services\ServiceOrderEventWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Inertia\Response;

class TicketController extends Controller
{
    /**
     * List tickets with optional search, status and priority filters.
     *
     * @return Response
     */
    public function index(TicketListRequest $request)
    {
        $data = $request->validated();
        $search = $data['search'] ?? null;
        $statuses_param = $data['statuses'] ?? null;
        $priorities_param = $data['priorities'] ?? null;
        $status_code_search = $data['status_code_search'] ?? null;
        $closed_by_ids_param = $data['closed_by_ids'] ?? null;

        [$status_key_collection, $priority_key_collection, $closed_by_id_collection] = $this->parseFilterParams($data);

        $query = $this->applyTicketFilters(
            Ticket::with([
                'asset.customer',
                'asset.linkedLocation',
                'asset.product.brand',
                'asset.product.productType',
            ]),
            $data
        );

        if (!is_string($search) || trim($search) === '') {
            $search = '';
        }

        $appends = ['search' => $search];
        if ($statuses_param) {
            $appends['statuses'] = $statuses_param;
        }
        if ($priorities_param) {
            $appends['priorities'] = $priorities_param;
        }
        if ($status_code_search) {
            $appends['status_code_search'] = $status_code_search;
        }
        if ($closed_by_ids_param) {
            $appends['closed_by_ids'] = $closed_by_ids_param;
        }

        $tickets = $request->listSort()
            ->apply($query->tap(AssistantFilter::from($request)), fn (Builder $query) => $query->orderByDesc('created_at'))
            ->paginate(20)->appends($appends)->withQueryString();

        $contracts_of = $request->user()->can('viewAny', MaintenanceContract::class)
            ? Asset::activeContractsCovering($tickets->getCollection()->pluck('asset_id')->filter()->all())
            : [];

        foreach ($tickets as $ticket) {
            $this->resolveAssetOwnership($ticket);
            $ticket->asset?->setAttribute('active_contracts', $contracts_of[$ticket->asset_id] ?? []);
        }

        $closed_by_options = User::whereIn(
            'id',
            Ticket::whereNotNull('closed_by_id')->distinct()->pluck('closed_by_id')
        )->orderBy('name')->get(['id', 'name']);

        /**
         * In één keer geteld en tegen de fasen aan gelegd die er zijn, zodat een
         * fase erbij niet stilzwijgend buiten de kaarten valt.
         */
        $counts_per_status = Ticket::query()
            ->selectRaw('status, count(*) as aantal')
            ->groupBy('status')
            ->pluck('aantal', 'status');

        $counts = collect(TicketStatusses::cases())
            ->mapWithKeys(fn (TicketStatusses $status) => [
                $status->name => (int) ($counts_per_status[$status->value] ?? 0),
            ]);

        $average_count = $counts->sum() === 0 ? 0 : $counts->sum() / $counts->count();

        $calc_pct_vs_avg = function ($count, $avg) {
            if ($avg == 0) {
                return $count > 0 ? 100 : 0;
            }

            return round((($count - $avg) / $avg) * 100, 2);
        };

        $open_count = $counts[TicketStatusses::open->name];
        $pending_count = $counts[TicketStatusses::in_behandeling->name];
        $waiting_count = $counts[TicketStatusses::wacht_op_klant->name];
        $closed_count = $counts[TicketStatusses::gesloten->name];

        $open_pct_vs_avg = $calc_pct_vs_avg($open_count, $average_count);
        $pending_pct_vs_avg = $calc_pct_vs_avg($pending_count, $average_count);
        $waiting_pct_vs_avg = $calc_pct_vs_avg($waiting_count, $average_count);
        $closed_pct_vs_avg = $calc_pct_vs_avg($closed_count, $average_count);

        return inertia('Tickets/IndexPage', [
            'tickets' => $tickets,
            'search' => $search,
            'openCount' => $open_count,
            'pendingCount' => $pending_count,
            'waitingCount' => $waiting_count,
            'closedCount' => $closed_count,
            'avgCount' => (int) round($average_count),
            'openPctVsAvg' => $open_pct_vs_avg,
            'pendingPctVsAvg' => $pending_pct_vs_avg,
            'waitingPctVsAvg' => $waiting_pct_vs_avg,
            'closedPctVsAvg' => $closed_pct_vs_avg,
            'activeStatuses' => $status_key_collection->values()->all(),
            'activePriorities' => $priority_key_collection->values()->all(),
            'statusOptions' => TicketStatusses::comboBoxArray(),
            'priorityOptions' => TicketPriorities::comboBoxArray(),
            'activeStatusCodeSearch' => $status_code_search ?? '',
            'activeClosedByIds' => $closed_by_id_collection->values()->all(),
            'closedByOptions' => $closed_by_options,
        ]);
    }

    /**
     * Split the CSV filter params (statuses, priorities, closed_by_ids) into collections.
     */
    private function parseFilterParams(array $data): array
    {
        $status_key_collection = collect(explode(',', (string) ($data['statuses'] ?? '')))
            ->filter(fn ($v) => trim($v) !== '')
            ->unique();
        $priority_key_collection = collect(explode(',', (string) ($data['priorities'] ?? '')))
            ->filter(fn ($v) => trim($v) !== '')
            ->unique();
        $closed_by_id_collection = collect(explode(',', (string) ($data['closed_by_ids'] ?? '')))
            ->filter(fn ($v) => trim($v) !== '')
            ->map(fn ($v) => (int) $v)
            ->filter()
            ->unique();

        return [$status_key_collection, $priority_key_collection, $closed_by_id_collection];
    }

    /**
     * Apply the search term and status/priority/status_code/closed_by filters to a ticket query.
     * Shared between index() and map() so the two views stay in sync.
     */
    private function applyTicketFilters($query, array $data)
    {
        [$status_key_collection, $priority_key_collection, $closed_by_id_collection] = $this->parseFilterParams($data);

        $status_cases = collect(TicketStatusses::cases())->keyBy(fn ($c) => $c->name);
        $priority_cases = collect(TicketPriorities::cases())->keyBy(fn ($c) => $c->name);

        $active_status_values = $status_key_collection
            ->map(fn ($k) => optional($status_cases->get($k))->value)
            ->filter()
            ->values();
        $active_priority_values = $priority_key_collection
            ->map(fn ($k) => optional($priority_cases->get($k))->value)
            ->filter()
            ->values();

        $search = $data['search'] ?? null;
        $status_code_search = $data['status_code_search'] ?? null;

        if (is_string($search) && trim($search) !== '') {
            $query = $this->applySearch($query, $search);
        }
        if ($active_status_values->isNotEmpty()) {
            $query->whereIn('status', $active_status_values->all());
        }
        if ($active_priority_values->isNotEmpty()) {
            $query->whereIn('priority', $active_priority_values->all());
        }
        if (is_string($status_code_search) && trim($status_code_search) !== '') {
            $query->where('status_code', 'like', '%' . $status_code_search . '%');
        }
        if ($closed_by_id_collection->isNotEmpty()) {
            $query->whereIn('closed_by_id', $closed_by_id_collection->all());
        }

        return $query;
    }

    /**
     * Show all tickets matching the current list filters as markers on a map,
     * grouped by customer (a customer's address holds the coordinates, not the ticket).
     * Closed tickets are excluded: the map is for locating outstanding work, not history.
     *
     * @return Response
     */
    public function map(TicketListRequest $request, RoutePlanner $route_planner)
    {
        $data = $request->validated();

        $query = $this->applyTicketFilters(
            Ticket::with('asset.customer', 'asset.linkedLocation')
                ->where('status', '!=', TicketStatusses::gesloten->value),
            $data
        );

        $tickets = $query->get(['id', 'subject', 'priority', 'status', 'asset_id']);

        foreach ($tickets as $ticket) {
            $this->resolveAssetOwnership($ticket);
        }

        $tickets = $tickets->filter(fn ($ticket) => $ticket->asset?->customer !== null)->values();

        $sees_contracts = $request->user()->can('viewAny', MaintenanceContract::class);
        $under_contract = $sees_contracts
            ? array_flip(Asset::idsUnderActiveContract($tickets->pluck('asset_id')->all()))
            : [];

        $items = $tickets
            ->groupBy(fn ($ticket) => $ticket->asset->linkedLocation
                ? 'loc:' . $ticket->asset->linkedLocation->id
                : 'cust:' . $ticket->asset->customer->id)
            ->map(function ($group) use ($under_contract) {
                $asset = $group->first()->asset;
                $location = $asset->linkedLocation;
                $customer = $asset->customer;

                return [
                    'type' => $location ? 'location' : 'customer',
                    'id' => $location ? $location->id : $customer->id,
                    'customer_id' => $customer->id,
                    'name' => $location ? ($customer->name . ' — ' . $location->title) : $customer->name,
                    'address' => $location ? $location->address : $customer->address,
                    'postal_code' => $location ? $location->postal_code : $customer->postal_code,
                    'city' => $location ? $location->city : $customer->city,
                    'lat' => $location ? $location->lat : $customer->lat,
                    'lon' => $location ? $location->lon : $customer->lon,
                    'on_contract' => $group->contains(fn ($ticket) => isset($under_contract[$ticket->asset_id])),
                    'tickets' => $group->map(fn ($ticket) => [
                        'id' => $ticket->id,
                        'subject' => $ticket->subject,
                        'priority' => $ticket->priority,
                        'status' => $ticket->status,
                        'on_contract' => isset($under_contract[$ticket->asset_id]),
                    ])->values(),
                ];
            })
            ->values();

        return inertia('Tickets/TicketsMap', [
            'items' => $items,
            'seesContracts' => $sees_contracts,
            'routePlanner' => $request->user()->can('routeplanner.use') ? $route_planner->forMap($request->user()) : null,
        ]);
    }

    /**
     * Apply multi-word search across subject, product brand/model/type, serial number and customer name.
     * Each word must match at least one of the fields (logical AND across words).
     * Customer name matches by asset tree, not by direct relation, so a ticket on a
     * part asset is still found by the name of the customer its root belongs to.
     */
    private function applySearch($query, ?string $term)
    {
        if (!is_string($term) || trim($term) === '') {
            return $query;
        }
        $words = preg_split('/\s+/', trim($term)) ?: [];
        foreach ($words as $word) {
            $query->where(function ($q) use ($word) {
                $matching_customer_ids = Customer::where('name', 'like', "%{$word}%")->pluck('id')->all();

                $q->where('subject', 'like', "%{$word}%")
                    ->orWhereHas('asset', function ($qa) use ($word) {
                        $qa->where('serial_number', 'like', "%{$word}%");
                    })
                    ->orWhereIn('asset_id', Asset::treeIdsForCustomers($matching_customer_ids))
                    ->orWhereHas('asset.product', function ($qp) use ($word) {
                        $qp->where('model', 'like', "%{$word}%")
                            ->orWhereHas('brand', function ($qb) use ($word) {
                                $qb->where('name', 'like', "%{$word}%");
                            })
                            ->orWhereHas('productType', function ($qt) use ($word) {
                                $qt->where('name', 'like', "%{$word}%");
                            });
                    });
            });
        }

        return $query;
    }

    /**
     * A part asset carries no customer or location of its own, so the ticket page
     * would otherwise render against a null customer. Fill both in from the root
     * asset it hangs under, matching Asset::resolvedCustomerId()/resolvedLocationId().
     */
    private function resolveAssetOwnership(Ticket $ticket): void
    {
        $asset = $ticket->asset;
        if (!$asset) {
            return;
        }

        if ($asset->customer === null) {
            $asset->setRelation('customer', $asset->resolvedCustomer());
        }
        if ($asset->linkedLocation === null) {
            $asset->setRelation('linkedLocation', $asset->resolvedLinkedLocation());
        }
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(TicketCreateRequest $request)
    {
        $ticket = app(CreateTicketAction::class)->execute(new NewTicket(
            asset_id: (int) $request->validated('asset_id'),
            subject: $request->validated('subject'),
            description: $request->validated('description'),
            status: $request->validated('status'),
            priority: $request->validated('priority'),
            created_by_id: $request->user()->id,
        ));

        return redirect()->back()->with([
            'success' => 'Storing is aangemaakt.',
            'extra' => [
                'ticket' => $ticket,
            ],
        ]);
    }

    /**
     * Show a single ticket with related asset, product and remarks.
     *
     * @return Response
     */
    public function show(TicketReadRequest $request, Ticket $ticket, ServiceOrderEventWidget $event_widget)
    {
        $ticket->load([
            'asset.customer',
            'asset.linkedLocation',
            'asset.product.productType',
            'asset.product.brand',
            'images',
            'customFields',
            'closedBy',
            'createdBy',
            'activities.user',
            'serviceOrder.serviceOrderStage',
            'serviceOrder.events',
            'serviceOrder.executingUsers',
            ...Document::relationsForPage('documents', $request->user()),
        ]);

        $ticket->remarks->load('user');

        $this->resolveAssetOwnership($ticket);

        return inertia('Tickets/ShowPage', [
            'ticket' => $ticket,
            'documentCategories' => DocumentCategory::forPicker(),
            'statusses' => TicketStatusses::comboBoxArray(),
            'priorities' => TicketPriorities::comboBoxArray(),
            'customFields' => $ticket->allCustomFieldsWithValues(),
            'eventWidgetEvents' => $this->eventWidgetEvents($ticket, $event_widget, $request->user()),
            'userRoles' => UserRole::orderBy('name')->get(['id', 'name', 'color']),
            'defaultLeadingColor' => GeneralSetting::get('planner_leading_color', 'event'),
            'worksOnIt' => $request->user()->can('worksOn', $ticket),
            ...$this->mechanicProps($ticket, $request->user()),

            /** Null als deze storing niet gevolgd wordt; anders het abonnement om weer uit te zetten. */
            'subscriptionId' => NotificationSubscription::where('user_id', $request->user()->id)
                ->forRecord($ticket)
                ->value('id'),
        ]);
    }

    /**
     * What the monteursweergave adds: whether this person executes the werkbon the
     * storing is on (then that view is where they start), and the materials booked
     * for this storing on that werkbon, with what the picker needs to book more.
     * Prices stay out: the storing page shows none, whoever reads it.
     *
     * @return array<string, mixed>
     */
    private function mechanicProps(Ticket $ticket, User $user): array
    {
        if (!$ticket->service_order_id) {
            return ['viewerExecutes' => false];
        }

        return [
            'viewerExecutes' => ServiceOrder::assignedTo($user)->whereKey($ticket->service_order_id)->exists(),
            'ticketMaterials' => $ticket->materialLines()->each->hidePrices(),
            'ticketFreeformMaterials' => $ticket->freeformMaterialLines(),
            ...(new MaterialPickerOptions)->props(false),
        ];
    }

    /**
     * The appointments of the werkbon this storing is on, as the werkbon screen
     * shows them to this user. Loaded apart from the storing so the storing's own
     * data does not carry every appointment's werkbon and customer along.
     */
    private function eventWidgetEvents(Ticket $ticket, ServiceOrderEventWidget $event_widget, User $user): Collection
    {
        if (!$ticket->service_order_id) {
            return collect();
        }

        return $event_widget->events(
            ServiceOrder::with(ServiceOrderEventWidget::relations())->findOrFail($ticket->service_order_id),
            $user,
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(TicketUpdateRequest $request, Ticket $ticket)
    {
        $ticket->update($request->validated());

        return redirect()->back()->with([
            'success' => $this->updateMessage($ticket),
            'extra' => [
                'ticket' => $ticket,
            ],
        ]);
    }

    /**
     * Names only what the save changed, because a screen sends just the field it
     * edits. A storing that is closed says that and nothing else.
     */
    private function updateMessage(Ticket $ticket): string
    {
        if ($ticket->wasChanged('status') && $ticket->status === TicketStatusses::gesloten->value) {
            return 'De storing is gesloten.';
        }

        $changes = array_filter([
            $ticket->wasChanged('status') ? "de status is nu '" . $ticket->status . "'" : null,
            $ticket->wasChanged('priority') ? "de prioriteit is nu '" . $ticket->priority . "'" : null,
        ]);

        return 'Storing is bijgewerkt' . ($changes ? ', ' . implode(' en ', $changes) : '') . '.';
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(TicketDestroyRequest $request, Ticket $ticket)
    {
        $ticket->delete();

        return redirect()->back()->with([
            'success' => 'Storing is verwijderd.',
            'extra' => [
                'ticket' => $ticket,
            ],
        ]);
    }

    /**
     * Each storing is saved on its own, so each says on its own timeline and its
     * customer's which status it got. The machine, the machines above a part and their
     * customer are loaded up front: telling the customer otherwise costs a few
     * queries per storing.
     */
    public function bulkUpdate(TicketBulkUpdateRequest $request, UpdateInBulk $update)
    {
        $owners = ['asset.customer', 'asset.parentAsset.customer', 'asset.parentAsset.parentAsset.customer'];

        $update->handle($request->selectedRecords()->with($owners), $request->bulkChanges());

        return redirect()->back()->with('success', 'Storingen bijgewerkt.');
    }
}
