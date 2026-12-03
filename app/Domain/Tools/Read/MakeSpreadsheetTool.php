<?php

namespace App\Domain\Tools\Read;

use App\Domain\Assistant\Reading\Diagnosis;
use App\Domain\Assistant\Reading\RecordKinds;
use App\Domain\Assistant\Reading\Sheet;
use App\Domain\Tools\Tool;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolProfile;
use App\Domain\Tools\ToolResult;
use App\Exceptions\Refusal;
use App\Models\AssistantSpreadsheet;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * An Excel file of anything this person may read, one or more worksheets with
 * the columns the question asks for, offered under the answer as a card where
 * the proposed columns can be changed before it is downloaded.
 *
 * The same read layer as read_records decides everything: the kinds come from
 * RecordKinds, the rows from each model's visibility scope, the fields from the
 * timeline's maps (Fields), the conditions from Conditions. What this adds is
 * the columns (Columns), the worksheets (Sheet) and keeping the request, so the
 * file is made when it is downloaded, for the person downloading it. See
 * docs/development/assistant-read-layer.md.
 *
 * The model sees how many rows there are and the first three, so it can tell
 * whether it chose the right columns; the rows themselves go into the file, not
 * into the chat.
 */
class MakeSpreadsheetTool implements Tool
{
    private const PREVIEW_ROWS = 3;

    public static function name(): string
    {
        return 'make_spreadsheet';
    }

    public function description(): string
    {
        return 'Maakt een Excel-bestand met een of meer werkbladen, elk met één rij per record van één soort dat aan where '
            . 'voldoet, in de kolommen die je voorstelt. De gebruiker krijgt een kaart met die kolommen (zelf aan te '
            . 'passen) en een downloadknop. Voor elke vraag om een lijst in Excel, een export of een overzicht om mee '
            . 'te werken, van alles wat de gebruiker mag lezen.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title' => [
                    'type' => 'string',
                    'description' => 'Korte titel voor het bestand, zoals "Werkbonnen Ab Ortse".',
                ],
                'sheets' => [
                    'type' => 'array',
                    'items' => ['type' => 'object'],
                    'description' => 'De werkbladen, hoogstens ' . Sheet::MAX_SHEETS . '. Per blad: kind (werkbon, storing, '
                        . 'machine, klant, afspraak, offerte, project, contactpersoon, ...), where zoals bij read_records, '
                        . 'columns: velden op volgorde ("order_date"; een verwijzing zoals customer_id komt als naam), '
                        . 'relatie.veld ("serviceOrderStage.name", "executingUsers.name", meerdere waarden in één cel) of '
                        . 'een relatie alleen voor het aantal ("events"); optioneel labels {"veld":"Kopje"}, offer: velden '
                        . 'om aan te bieden zonder ze aan te vinken, sort en descending, split_by: een veld voor één '
                        . 'tabblad per waarde ("service_order_stage_id"), en title. details: onder elke rij de records '
                        . 'van een relatie, zoals {"relation":"assignments","columns":["user_id","planned_hours",'
                        . '"worked_hours"]} (uren per monteur), ook met where, labels, offer en sort. '
                        . 'Een onbekend veld geeft de lijst.',
                ],
            ],
            'required' => ['sheets'],
            'additionalProperties' => false,
        ];
    }

    /**
     * As read_records, for every sheet: may this person read the kind at all. An
     * unknown kind, or one the assistant never reads, passes so execute can say
     * which exist.
     */
    public function authorize(User $user, array $arguments): bool
    {
        foreach (is_array($arguments['sheets'] ?? null) ? $arguments['sheets'] : [] as $sheet) {
            $class = RecordKinds::classFor(is_array($sheet) && is_string($sheet['kind'] ?? null) ? $sheet['kind'] : null);

            if ($class !== null && RecordKinds::isReadable($class) && !RecordKinds::mayRead($class, $user)) {
                return false;
            }
        }

        return true;
    }

    /** Soort, voorwaarden en kolommen moeten uit de vraag naar velden vertaald worden, net als bij read_records. */
    public static function difficulty(): int
    {
        return 5;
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
        $input = $call->argument('sheets');

        if (!is_array($input) || !array_is_list($input) || $input === []) {
            return ToolResult::failed('Geef in sheets een lijst met minstens één blad: [{"kind": "werkbon", "columns": ["id", "order_date"]}].');
        }

        if (count($input) > Sheet::MAX_SHEETS) {
            return ToolResult::failed('Hoogstens ' . Sheet::MAX_SHEETS . ' werkbladen in één bestand.');
        }

        $sheets = [];
        $report = [];
        $cards = [];

        foreach ($input as $index => $described) {
            $prefix = count($input) > 1 ? 'Blad ' . ($index + 1) . ': ' : '';

            try {
                $sheet = Sheet::fromInput($call->user, $described);
                $count = $sheet->count();
                $tabs = $sheet->split_by === null ? null : array_column($sheet->tabs(), 'title');
                $options = $sheet->columns->options(is_array($described['offer'] ?? null) ? $described['offer'] : []);
                $detail_options = $sheet->details?->columns->options(is_array($described['details']['offer'] ?? null) ? $described['details']['offer'] : []);
                $preview = $count === 0 ? [] : $sheet->preview(self::PREVIEW_ROWS);
            } catch (Refusal $refusal) {
                return ToolResult::failed($prefix . $refusal->getMessage());
            }

            $sheets[] = $sheet;
            $report[] = array_filter([
                'blad' => $sheet->name(),
                'soort' => RecordKinds::noun($sheet->class),
                'aantal' => $count,
                'kolommen' => $sheet->columns->labels(),
                'te_kiezen' => array_column($options, 'label'),
                'tabbladen' => $tabs,
                'eronder' => $sheet->details === null ? null : [
                    'soort' => RecordKinds::plural($sheet->details->class),
                    'kolommen' => $sheet->details->columns->labels(),
                    'te_kiezen' => array_column($detail_options, 'label'),
                ],
                'voorbeeld' => $preview,
                'samenvatting' => $sheet->conditions->describe($sheet->where),
                'gelezen_als' => $sheet->read_as ?: null,
                'let_op' => (new Diagnosis($sheet->class, $call->user))->of($sheet->where, $count) ?: null,
            ], fn ($value) => $value !== null);
            $cards[] = [
                'name' => $sheet->name(),
                'rows' => $count,
                'tabs' => $tabs === null ? 0 : count($tabs),
                'columns' => $sheet->columns->specs(),
                'options' => $options,
                'details' => $sheet->details === null ? null : [
                    'name' => 'Onder elke ' . RecordKinds::noun($sheet->class) . ': ' . Str::lcfirst($sheet->details->name()),
                    'columns' => $sheet->details->columns->specs(),
                    'options' => $detail_options,
                ],
            ];
        }

        $total = array_sum(array_column($report, 'aantal'));

        if ($total === 0) {
            return ToolResult::ok(
                ['bladen' => $report, 'opmerking' => 'Geen records die hieraan voldoen, dus geen bestand.'],
                'Niets om in een bestand te zetten',
            );
        }

        $title = trim((string) $call->stringArgument('title')) ?: $sheets[0]->name();
        $spreadsheet = AssistantSpreadsheet::record($call->user, $title, $sheets);
        $most = AssistantSpreadsheet::maxRows();
        $rows = min($total, $most);

        $note = 'De gebruiker krijgt onder je antwoord een kaart met de kolommen die je koos als voorstel (te_kiezen kan '
            . 'hij erbij aanklikken) en een knop om het bestand te downloaden. Noem de kolommen niet nog eens, zet er '
            . 'geen link naar in je tekst en zet de rijen niet in de chat; zeg in één zin wat erin staat.';

        $lines = array_sum(array_map(fn (Sheet $sheet) => $sheet->lines($most + 1), $sheets));

        if ($lines > $most) {
            $note .= array_filter($sheets, fn (Sheet $sheet) => $sheet->details !== null) === []
                ? ' Er zijn samen ' . $total . ' rijen en het bestand heeft de eerste ' . $rows . ': zeg dat, en dat een '
                    . 'smallere vraag de rest geeft.'
                : ' Met wat er onder elke rij staat zijn het meer dan ' . $most . ' regels, en meer heeft het bestand niet: '
                    . 'zeg dat de laatste rijen wegvallen, en dat een smallere vraag de rest geeft.';
        }

        return ToolResult::ok([
            'bladen' => $report,
            'rijen' => $rows,
            'download' => [
                'spreadsheet' => $spreadsheet->uuid,
                'title' => $spreadsheet->title,
                'rows' => $rows,
                'kinds' => array_values(array_unique(array_map(fn (Sheet $sheet) => RecordKinds::noun($sheet->class), $sheets))),
                'sheets' => $cards,
            ],
            'opmerking' => $note,
        ], 'Excel met ' . $rows . ' rijen');
    }
}
