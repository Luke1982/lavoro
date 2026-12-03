<?php

namespace App\Domain\Tools\Read;

use App\Domain\Assistant\Reading\Conditions;
use App\Domain\Assistant\Reading\TextSearch;
use App\Domain\Tools\Tool;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolProfile;
use App\Domain\Tools\ToolResult;
use App\Models\User;

/**
 * A word or number looked for in every kind at once, for the question that
 * names a thing without saying where it is. See TextSearch.
 */
class SearchEverywhereTool implements Tool
{
    public static function name(): string
    {
        return 'search_everywhere';
    }

    public function description(): string
    {
        return 'Zoekt een woord of nummer in alle soorten records tegelijk: namen, titels, nummers en omschrijvingen. '
            . 'Gebruik dit als iemand iets noemt zonder dat vaststaat in welke soort het staat ("is de subsidie al '
            . 'aangevraagd"), in plaats van soort voor soort te zoeken. Per soort het aantal en de beste treffers.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'description' => 'Het woord of nummer uit de vraag, geen hele zin.'],
            ],
            'required' => ['query'],
            'additionalProperties' => false,
        ];
    }

    /** Each kind is searched only where this person may read it. */
    public function authorize(User $user, array $arguments): bool
    {
        return true;
    }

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
        $query = (string) $call->stringArgument('query');

        if (Conditions::wordsOf($query) === []) {
            return ToolResult::failed('Geef een woord of nummer van minstens twee tekens.');
        }

        $found = (new TextSearch($call->user))->everywhere($query);

        if (($found['soorten'] ?? []) === []) {
            return ToolResult::ok($found + ['note' => 'Nergens gevonden in wat deze gebruiker mag lezen.'], 'Nergens gevonden.');
        }

        return ToolResult::ok($found, 'Gevonden in ' . count($found['soorten']) . ' soort(en).');
    }
}
