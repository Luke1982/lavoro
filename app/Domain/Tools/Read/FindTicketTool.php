<?php

namespace App\Domain\Tools\Read;

use App\Domain\Assistant\Reading\RecordReader;
use App\Domain\Planning\Clock;
use App\Domain\Tools\Read\Concerns\ReportsTheWholeCount;
use App\Domain\Tools\Tool;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolProfile;
use App\Domain\Tools\ToolResult;
use App\Enums\TicketStatusses;
use App\Models\Ticket;
use App\Models\User;

/**
 * Reads storingen: what is wrong, on which machine, and who dealt with it.
 *
 * The machine is the point. A storing's history records that a priority moved
 * from Laag to Hoog and little else, so working from the timeline alone leaves
 * the assistant unable to say which machine a storing is even about — while the
 * link sits in plain view at the top of the page.
 */
class FindTicketTool implements Tool
{
    use ReportsTheWholeCount;

    public static function name(): string
    {
        return 'find_tickets';
    }

    public function description(): string
    {
        return 'Zoekt storingen met de machine, de klant en de werkbon erbij, en wie de storing afsloot. '
            . 'Gebruik dit bij elke vraag over een storing: welke machine het betreft, wat er speelt, '
            . 'of wie eerder een vergelijkbare storing heeft opgelost.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'ids' => [
                    'type' => 'array',
                    'items' => ['type' => 'integer'],
                    'description' => 'Haal deze storingen op via hun nummer.',
                ],
                'status' => [
                    'type' => 'string',
                    'description' => 'Beperk tot storingen met deze status. Vraagt iemand wat er "open" '
                        . 'staat, gebruik dat dan hier — anders krijg je ook alles wat al gesloten is en '
                        . 'lijkt de lijst veel langer dan het werk dat er nog ligt.',
                ],
                'query' => [
                    'type' => 'string',
                    'description' => 'Vrije zoektekst in onderwerp of omschrijving.',
                ],
                'asset_id' => [
                    'type' => 'integer',
                    'description' => 'Beperk tot storingen op deze machine.',
                ],
                'customer_id' => [
                    'type' => 'integer',
                    'description' => 'Beperk tot storingen bij deze klant.',
                ],
                'product_id' => [
                    'type' => 'integer',
                    'description' => 'Beperk tot storingen op machines van dit product. '
                        . 'Handig om te zien wie ervaring heeft met een bepaald type machine.',
                ],
                'created_from' => [
                    'type' => 'string',
                    'description' => 'Binnengekomen vanaf deze dag, JJJJ-MM-DD.',
                ],
                'created_before' => [
                    'type' => 'string',
                    'description' => 'Binnengekomen voor deze dag, JJJJ-MM-DD.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    /**
     * Everyone may ask; the scope on Ticket decides what comes back, which is the
     * same set they would get by opening the storingen they have access to.
     */
    public function authorize(User $user, array $arguments): bool
    {
        return true;
    }

    /** Een storing opzoeken en de machine, klant en afsluiter eruit lezen; filteren op een paar velden. */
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

        $query = Ticket::query()
            ->visibleTo($call->user)
            ->with([
                'asset:id,serial_number,product_id,customer_id',
                'asset.product:id,brand_id,model',
                'asset.product.brand:id,name',
                'asset.customer:id,name',
                'closedBy:id,name',
                'serviceOrder:id,description',
            ]);

        if ($ids = $call->integerListArgument('ids')) {
            $query->whereIn('id', $ids);
        }

        if ($search = $call->stringArgument('query')) {
            $like = $call->likeArgument('query');
            $query->where(fn ($q) => $q
                ->where('subject', 'like', $like)
                ->orWhere('description', 'like', $like));
        }

        if (filled($wanted_status = $call->stringArgument('status'))) {
            /**
             * Matched against the statuses this application has, rather than as
             * free text. A LIKE answers "open" with anything containing it, and a
             * status that exists nowhere comes back as nought storingen — a
             * confident answer to a question never really asked.
             *
             * From the enum rather than from a distinct over the table: the list
             * is what the application allows, not what happens to have been
             * recorded, and it costs no query.
             */
            $known = collect(TicketStatusses::cases())->map(fn (TicketStatusses $case) => $case->value);
            $status = $known->first(fn (string $name) => mb_strtolower($name) === mb_strtolower($wanted_status));

            if ($status === null) {
                return ToolResult::failed(
                    'Onbekende status "' . $wanted_status . '". Bestaande statussen: ' . $known->implode(', ') . '.'
                );
            }

            $query->where('status', $status);
        }

        if ($asset_id = $call->integerArgument('asset_id')) {
            $query->where('asset_id', $asset_id);
        }

        if ($customer_id = $call->integerArgument('customer_id')) {
            $query->whereHas('asset', fn ($q) => $q->where('customer_id', $customer_id));
        }

        if ($product_id = $call->integerArgument('product_id')) {
            $query->whereHas('asset', fn ($q) => $q->where('product_id', $product_id));
        }

        if ($complaint = $call->invalidDateAmong('created_from', 'created_before')) {
            return ToolResult::failed($complaint);
        }

        $from = $call->dateArgument('created_from');
        $before = $call->dateArgument('created_before');

        /** From midnight here, not midnight UTC, or Monday's first storing counts as last week's. */
        $query
            ->when($from, fn ($q) => $q->where('created_at', '>=', Clock::startOfLocalDay($from)))
            ->when($before, fn ($q) => $q->where('created_at', '<', Clock::startOfLocalDay($before)));

        $matching = clone $query;
        $tickets = $query->orderByDesc('id')->limit($limit)->get();

        $rows = $tickets->map(fn (Ticket $ticket) => [
            'ticket_id' => $ticket->id,
            'subject' => $ticket->subject,
            'description' => $ticket->description,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'status_code' => $ticket->status_code,
            'created_at' => $ticket->created_at ? Clock::toLocal($ticket->created_at)->toDateString() : null,
            'asset_id' => $ticket->asset_id,
            'machine' => $ticket->asset?->product?->display_name,
            'serial_number' => $ticket->asset?->serial_number,
            'product_id' => $ticket->asset?->product_id,
            'customer' => $ticket->asset?->customer?->name,
            'customer_id' => $ticket->asset?->customer_id,
            'service_order_id' => $ticket->service_order_id,
            'closed_on' => $ticket->closed_on,
            'closed_by' => $ticket->closedBy?->name,
            'closed_by_id' => $ticket->closed_by_id,
        ])->all();
        $rows = app(RecordReader::class)->alongside($rows, $tickets, $call->user);

        return $this->answerWithCount(['tickets' => $rows], count($rows), $matching, $limit, 'storingen');
    }
}
