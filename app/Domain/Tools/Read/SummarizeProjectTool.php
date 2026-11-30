<?php

namespace App\Domain\Tools\Read;

use App\Domain\Tools\Tool;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolProfile;
use App\Domain\Tools\ToolResult;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectOverview;
use Illuminate\Support\Arr;

/**
 * One rounded picture of a project, so the assistant does not have to make four
 * calls and stitch the answers together.
 *
 * The picture itself is ProjectOverview, the same one the planner shows beside a
 * project's bar, and its numbers come from ProjectFigures, so the assistant, the
 * planner, the project page and the export never disagree about how far a
 * project has got.
 */
class SummarizeProjectTool implements Tool
{
    public static function name(): string
    {
        return 'summarize_project';
    }

    public function description(): string
    {
        return 'Geeft een overzicht van één project: klant, projectleider, status en looptijd, de mijlpalen '
            . 'en hoeveel dagen ze te laat zijn, de werkbonnen en de uren tegenover het budget. Gebruik dit '
            . 'als iemand vraagt hoe een project ervoor staat. De geschiedenis, zoals wie de status '
            . 'veranderde, staat hier niet in: zoek die met search_activity en subject_type "project".';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'project_id' => [
                    'type' => 'integer',
                    'description' => 'Het id van het project, te vinden met find_project.',
                ],
            ],
            'required' => ['project_id'],
            'additionalProperties' => false,
        ];
    }

    /**
     * Asked of this project when it exists. One that does not is left to execute,
     * which says so, rather than reported as a refusal.
     */
    public function authorize(User $user, array $arguments): bool
    {
        $project = Project::find((int) ($arguments['project_id'] ?? 0));

        return $project ? $user->can('view', $project) : $user->can('viewAny', Project::class);
    }

    /** Eén argument, maar het vraagt wel te zien dat een overzicht gevraagd wordt in plaats van een losse zoekopdracht. */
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

    /**
     * Amounts that are left out are said to be left out, or a missing amount reads
     * as nothing having been spent.
     */
    public function execute(ToolCall $call): ToolResult
    {
        $project = Project::find($call->integerArgument('project_id'));

        if (!$project) {
            return ToolResult::notFound('Project');
        }

        $limit = (int) config('assistant.max_results', 25);
        $overview = app(ProjectOverview::class)->of($project, $call->user, $limit);
        $total_orders = Arr::pull($overview, 'total_orders');
        $shown = count($overview['service_orders']);

        $notes = [];

        if ($shown < $total_orders) {
            $notes[] = 'Van de ' . $total_orders . ' werkbonnen zie je hier de laatste ' . $shown
                . '; de aantallen in figures gaan over allemaal.';
        }

        if ($overview['figures']['money'] === null) {
            $notes[] = 'Bedragen zijn weggelaten omdat deze gebruiker ze niet mag zien; noem of schat er geen.';
        }

        if ($notes !== []) {
            $overview['note'] = implode(' ', $notes);
        }

        return ToolResult::ok($overview, 'Overzicht van project ' . $project->label() . '.');
    }
}
