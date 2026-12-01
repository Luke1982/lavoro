<?php

namespace App\Http\Requests\Concerns;

use App\Support\BulkSelection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A bulk action on records picked in a list. A selection larger than
 * BulkSelection::LIMIT is refused up front with a message saying how many fit,
 * before anything is changed; seesEverySelected() refuses one holding a record
 * out of sight.
 *
 * @mixin FormRequest
 */
trait LimitsBulkSelection
{
    /** @return array<int, string> */
    protected function bulkSelectionRules(): array
    {
        return ['required', 'array', 'min:1', 'max:' . BulkSelection::LIMIT];
    }

    /**
     * Whether this person can see every record picked. One id out of their sight
     * refuses the whole selection, as opening that record by its address would.
     *
     * @param  class-string<Model>  $model  A model with a visibleTo scope.
     * @param  string  $field  The input holding the selected ids.
     */
    protected function seesEverySelected(string $model, string $field): bool
    {
        $ids = (array) $this->input($field);

        return $model::visibleTo($this->user())->whereKey($ids)->count() === $model::whereKey($ids)->count();
    }

    /**
     * The sentence BulkSelection::tooMany() writes, for the field holding the ids.
     *
     * @param  string  $field  The input holding the selected ids.
     * @param  string  $records  What was picked, in the plural: "storingen".
     * @param  string  $action  What happens to them: "bijwerken".
     * @return array<string, string>
     */
    protected function bulkSelectionMessages(string $field, string $records, string $action): array
    {
        return [
            $field . '.max' => BulkSelection::tooMany(count((array) $this->input($field)), $records, $action),
        ];
    }
}
