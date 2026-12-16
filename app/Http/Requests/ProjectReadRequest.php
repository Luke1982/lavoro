<?php

namespace App\Http\Requests;

use App\Enums\ProjectStatuses;
use App\Http\Requests\Concerns\SortsList;
use App\Models\AssistantFilter;
use App\Models\Project;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;

class ProjectReadRequest extends FormRequest
{
    use SortsList;

    /**
     * The list opens on the projects still running; 'all' is said out loud to see
     * every one. A list opened with the assistant's filter opens on every status:
     * the filter was counted over all of them.
     */
    public const RUNNING = 'running';

    public const EVERY_STATUS = 'all';

    public function authorize(): bool
    {
        $project = $this->route('project');
        if ($project) {
            return $this->user()->can('view', $project);
        }

        return $this->user()->can('viewAny', Project::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'nullable', 'in:' . implode(',', [
                self::RUNNING,
                self::EVERY_STATUS,
                ...array_column(ProjectStatuses::cases(), 'value'),
            ])],
            'manager' => ['sometimes', 'nullable', 'integer'],
            'customer' => ['sometimes', 'nullable', 'integer'],
            ...$this->sortRules(),
        ];
    }

    /** @return array{search: string, status: string, manager: ?int, customer: ?int} */
    public function listQuery(): array
    {
        return [
            'search' => trim((string) $this->validated('search', '')),
            'status' => $this->validated('status') ?? (AssistantFilter::isAsked($this) ? self::EVERY_STATUS : self::RUNNING),
            'manager' => $this->validated('manager') ? (int) $this->validated('manager') : null,
            'customer' => $this->validated('customer') ? (int) $this->validated('customer') : null,
        ];
    }

    protected function sortColumns(): array
    {
        return [
            'number' => fn (Builder $query, string $direction) => $query->inNumberOrder($direction),
            'title' => 'title',
            'customer' => 'customer.name',
            'end_date' => 'end_date',
            'status' => ListSort::inCaseOrder('status', ProjectStatuses::class),
        ];
    }
}
