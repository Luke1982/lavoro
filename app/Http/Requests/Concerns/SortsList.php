<?php

namespace App\Http\Requests\Concerns;

use App\Support\ListSort;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A list whose columns sort when their title is clicked: `?sort=customer&direction=desc`.
 * The request names the columns once, in sortColumns(); that list is both what is
 * accepted and how each column sorts. A column only some people may see belongs in
 * the list only for them, or the order would give its values away.
 *
 * @mixin FormRequest
 */
trait SortsList
{
    /**
     * What each sortable column sorts on, as ListSort describes.
     *
     * @return array<string, string|Closure(Builder, string): mixed>
     */
    abstract protected function sortColumns(): array;

    /** @return array<string, array<int, mixed>> */
    protected function sortRules(): array
    {
        return [
            'sort' => ['sometimes', 'nullable', Rule::in(array_keys($this->sortColumns()))],
            'direction' => ['sometimes', 'nullable', Rule::in(ListSort::DIRECTIONS)],
        ];
    }

    public function listSort(): ListSort
    {
        return new ListSort(
            $this->sortColumns(),
            $this->validated('sort'),
            $this->validated('direction') ?? 'asc',
        );
    }
}
