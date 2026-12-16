<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Changes the same fields on a selection of records, as the drawer behind a list's
 * "Bewerken" button sends them: the ids of the records, and only the fields that
 * were ticked. A field that arrives empty is emptied on every record.
 *
 * The selection arrives as `<model>_ids` (`ticket_ids`, `service_order_ids`) and is
 * bounded like every bulk action (LimitsBulkSelection). bulkFieldRules() names the
 * fields this person may change, with their rules; a field left out for them is
 * ignored when sent, so a field they may not touch is never changed through here.
 * Nothing ticked at all is refused with a sentence that says so.
 *
 * @mixin FormRequest
 */
trait EditsFieldsInBulk
{
    use LimitsBulkSelection;

    /** @return class-string<Model> What the selection is made of. */
    abstract protected function bulkModel(): string;

    /**
     * The fields this person may change on every selected record, with their rules.
     * A field they may not change is null, or absent.
     *
     * @return array<string, array<int, mixed>|null>
     */
    abstract protected function bulkFieldRules(): array;

    /**
     * The ticked fields with their new values.
     *
     * @return array<string, mixed>
     */
    public function bulkChanges(): array
    {
        return $this->safe()->only($this->sentBulkFields());
    }

    /** The records picked, once the request is valid. */
    public function selectedRecords(): Builder
    {
        return $this->bulkModel()::query()->whereKey($this->validated($this->selectionField()));
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (!$this->changesSomething()) {
                $validator->errors()->add($this->selectionField(), 'Vink minstens één veld aan om te wijzigen.');
            }
        });
    }

    /**
     * The selection, bounded, and the fields this person may change.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function bulkRules(): array
    {
        return [
            $this->selectionField() => $this->bulkSelectionRules(),
            $this->selectionField() . '.*' => ['integer', Rule::exists($this->bulkModel(), 'id')],
            ...$this->allowedBulkFieldRules(),
        ];
    }

    /**
     * The sentence for a selection over the limit.
     *
     * @param  string  $records  What was picked, in the plural: "storingen".
     * @return array<string, string>
     */
    protected function bulkMessages(string $records): array
    {
        return $this->bulkSelectionMessages($this->selectionField(), $records, 'bijwerken');
    }

    /** Whether this person can see every record picked, for a model with a visibleTo scope. */
    protected function seesTheSelection(): bool
    {
        return $this->seesEverySelected($this->bulkModel(), $this->selectionField());
    }

    protected function selectionField(): string
    {
        return Str::snake(class_basename($this->bulkModel())) . '_ids';
    }

    /** Whether anything was ticked. A request that changes more than fields says so here. */
    protected function changesSomething(): bool
    {
        return $this->sentBulkFields() !== [];
    }

    /** @return array<string, array<int, mixed>> */
    protected function allowedBulkFieldRules(): array
    {
        return array_filter($this->bulkFieldRules());
    }

    /**
     * Which of the fields this person may change were ticked.
     *
     * @return array<int, string>
     */
    protected function sentBulkFields(): array
    {
        return array_keys(array_intersect_key($this->allowedBulkFieldRules(), $this->all()));
    }
}
