<?php

namespace App\Domain\Tools\Read;

use App\Domain\Assistant\Reading\PageReader;
use App\Domain\Tools\Tool;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolProfile;
use App\Domain\Tools\ToolResult;
use App\Models\User;

/**
 * Opens a page of Lavoro as the person asking, so the assistant sees what they
 * see (PageReader).
 *
 * The read tools answer what can be counted and searched, kind by kind, and a
 * page shows more than a kind's own columns: a product's installation
 * materials, its suppliers' article numbers, which list its quote materials
 * come from. Asked about those, the assistant said Lavoro did not keep them,
 * while they were on the screen in front of the person asking.
 */
class OpenPageTool implements Tool
{
    public static function name(): string
    {
        return 'open_page';
    }

    public function description(): string
    {
        return 'Opent een pagina van Lavoro als deze gebruiker en geeft wat erop staat: precies wat '
            . 'de gebruiker ziet, met dezelfde rechten. Gebruik dit voor wat er op een pagina staat of '
            . 'bij een record hoort (de montagematerialen of leveranciers van een product, alles op '
            . 'een werkbon) en voor de pagina waar de gebruiker naar kijkt. Tellen en zoeken over '
            . 'veel records doe je met read_records.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'path' => [
                    'type' => 'string',
                    'description' => 'Het adres van de pagina, zoals /products/20.',
                ],
            ],
            'required' => ['path'],
            'additionalProperties' => false,
        ];
    }

    /** The page's own route decides, as this person: what it refuses them comes back as a refusal. */
    public function authorize(User $user, array $arguments): bool
    {
        return true;
    }

    /** Een adres invullen dat in de context of in een eerder antwoord staat. */
    public static function difficulty(): int
    {
        return 2;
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
        $page = app(PageReader::class)->read((string) $call->stringArgument('path'), $call->user);

        return is_string($page) ? ToolResult::failed($page) : ToolResult::ok($page, 'Pagina ' . $page['adres'] . ' geopend.');
    }
}
