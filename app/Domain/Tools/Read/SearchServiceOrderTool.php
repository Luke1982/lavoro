<?php

namespace App\Domain\Tools\Read;

use App\Domain\Assistant\Reading\RecordReader;
use App\Domain\Tools\Read\Concerns\ReportsTheWholeCount;
use App\Domain\Tools\Tool;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolProfile;
use App\Domain\Tools\ToolResult;
use App\Models\Contact;
use App\Models\ServiceOrder;
use App\Models\User;

/**
 * Reads werkbonnen through the same visibility scope the index page uses, so a
 * monteur asking the assistant sees exactly the orders they would see by
 * clicking through the interface, and never one more.
 */
class SearchServiceOrderTool implements Tool
{
    use ReportsTheWholeCount;

    public static function name(): string
    {
        return 'search_service_orders';
    }

    public function description(): string
    {
        return 'Zoekt werkbonnen op nummer, omschrijving, klant, adres, fase, monteur, '
            . 'inkoopordernummer of factuurnummer, eventueel beperkt tot klanten, contactpersonen of alleen open werkbonnen. '
            . 'Gebruik dit voor vragen als "welke werkbonnen staan nog open bij klant X" '
            . 'of "welke werkbonnen lopen er op de Dorpsstraat".';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'description' => 'Vrije zoektekst, gezocht in al die velden.',
                ],
                'ids' => [
                    'type' => 'array',
                    'items' => ['type' => 'integer'],
                    'description' => 'Haal deze werkbonnen op via hun nummer.',
                ],
                'customer_ids' => [
                    'type' => 'array',
                    'items' => ['type' => 'integer'],
                    'description' => 'Beperk tot deze klanten. Geef ze in één keer mee, '
                        . 'niet één zoekopdracht per klant.',
                ],
                'contact_ids' => [
                    'type' => 'array',
                    'items' => ['type' => 'integer'],
                    'description' => 'Beperk tot werkbonnen met deze contactpersonen (contact_id uit find_customer).',
                ],
                'only_open' => [
                    'type' => 'boolean',
                    'description' => 'Alleen werkbonnen die nog niet afgesloten zijn.',
                ],
                'planning' => [
                    'type' => 'string',
                    'enum' => ['ongepland', 'gepland'],
                    'description' => 'ongepland: zoals de lijst van de planner. gepland: ingepland, nog niet uitgevoerd.',
                ],
                'with_contract' => [
                    'type' => 'boolean',
                    'description' => 'Bij ongepland ook contractwerkbonnen, die de planner standaard verbergt.',
                ],
                'ordered_from' => [
                    'type' => 'string',
                    'description' => 'Datum opdracht vanaf deze dag, JJJJ-MM-DD.',
                ],
                'ordered_before' => [
                    'type' => 'string',
                    'description' => 'Datum opdracht voor deze dag, JJJJ-MM-DD.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function authorize(User $user, array $arguments): bool
    {
        return $user->can('viewAny', ServiceOrder::class);
    }

    /** Acht filters, waarvan hooguit twee of drie tegelijk uit een zin komen. */
    public static function difficulty(): int
    {
        return 3;
    }

    public function requiresConfirmation(): bool
    {
        return false;
    }

    public static function availableTo(): array
    {
        return ToolProfile::all();
    }

    public function execute(ToolCall $call): ToolResult
    {
        $limit = (int) config('assistant.max_results', 25);
        $search = $call->stringArgument('query');
        $customer_ids = $call->integerListArgument('customer_ids');
        $contact_ids = $call->integerListArgument('contact_ids');
        $ids = $call->integerListArgument('ids');
        $sees_contacts = $call->user->can('viewAny', Contact::class);

        if ($contact_ids !== [] && !$sees_contacts) {
            return ToolResult::failed('Deze gebruiker mag geen contactpersonen zien, dus ook niet op contactpersoon zoeken.');
        }

        $query = ServiceOrder::query()
            ->visibleTo($call->user)
            ->with([
                'customer:id,name',
                'serviceOrderStage:id,name,is_closed_state,is_invoiced_state',
                'linkedLocation:id,title,address,postal_code,city',
            ])
            ->when($sees_contacts, fn ($q) => $q->with('contact:id,first_name,last_name'));

        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        if ($customer_ids !== []) {
            $query->whereIn('customer_id', $customer_ids);
        }

        if ($contact_ids !== []) {
            $query->whereIn('contact_id', $contact_ids);
        }

        if (filled($search)) {
            $query->matchesSearch($search);
        }

        /**
         * Open is the absence of a closed stage, not the presence of an open one.
         * An order that never got a stage is open by ServiceOrder::is_closed, and
         * asking for a stage that says so would silently drop every one of them.
         */
        if ($call->booleanArgument('only_open')) {
            $query->whereDoesntHave('serviceOrderStage', fn ($sq) => $sq->closesOrder());
        }

        /**
         * Ongepland is the planner's own list, with contract werkbonnen hidden as
         * its switch hides them by default. Gepland is read off the stage as well:
         * the stage moves on once the work is done, an appointment in the past
         * does not.
         */
        $planning = $call->stringArgument('planning');

        if ($planning === 'ongepland') {
            $query->awaitingPlanning();

            if (!$call->booleanArgument('with_contract')) {
                $query->whereNull('maintenance_contract_id');
            }
        } elseif ($planning === 'gepland') {
            $query->whereHas('serviceOrderStage', fn ($sq) => $sq
                ->where('is_planned_state', true)
                ->whereNot(fn ($closing) => $closing->closesOrder()));
        } elseif (filled($planning)) {
            return ToolResult::failed('planning is ongepland of gepland.');
        }

        if ($complaint = $call->invalidDateAmong('ordered_from', 'ordered_before')) {
            return ToolResult::failed($complaint);
        }

        $from = $call->dateArgument('ordered_from');
        $before = $call->dateArgument('ordered_before');

        $query
            ->when($from, fn ($q) => $q->where('order_date', '>=', $from->toDateString()))
            ->when($before, fn ($q) => $q->where('order_date', '<', $before->toDateString()));

        $matching = clone $query;
        $orders = $query->orderByDesc('id')->limit($limit)->get();

        $rows = $orders->map(fn (ServiceOrder $order) => [
            'service_order_id' => $order->id,
            'description' => $order->description,
            'customer' => $order->customer?->name,
            'where' => $order->linkedLocation?->addressLine(),
            'customer_id' => $order->customer_id,
            ...($sees_contacts ? ['contact' => $order->contact?->full_name] : []),
            'order_date' => $order->order_date?->toDateString(),
            'stage' => $order->serviceOrderStage?->name,
            'is_closed' => $order->is_closed,
            'closed_on' => $order->closed_on,
        ])->all();
        $rows = app(RecordReader::class)->alongside($rows, $orders, $call->user);

        return $this->answerWithCount(['service_orders' => $rows], count($rows), $matching, $limit, 'werkbonnen');
    }
}
