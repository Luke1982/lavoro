<?php

namespace App\Domain\ModuleFields;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What a branch module adds to the page of an ordinary record: a block of its own
 * fields, kept in the module's own tables and saved through one generic route.
 *
 * The show pages draw every block the same way and never ask which module it came
 * from, so a new module adds a block here and touches no page. Only blocks of a
 * module the customer has are ever built (ModuleBlocks).
 *
 * @template TModel of Model
 */
abstract class ModuleBlock
{
    /**
     * Unique and stable: it is part of the route that saves the block. Letters,
     * digits and dashes only ('rme-customer'): the assistant's perform_action takes
     * no other route parameter.
     */
    abstract public function key(): string;

    /** The module a customer needs for this block, as in the central modules table. */
    abstract public function module(): string;

    /** @return class-string<TModel> */
    abstract public function model(): string;

    abstract public function title(): string;

    public function subtitle(): string
    {
        return '';
    }

    /** A name from the page's lucide icon map. */
    public function icon(): string
    {
        return 'Layers';
    }

    /** @param  TModel  $record */
    public function appliesTo(Model $record): bool
    {
        return true;
    }

    /**
     * @param  TModel  $record
     * @return array<int, ModuleField>
     */
    abstract public function fields(Model $record): array;

    /**
     * Every field 'sometimes': the page saves one field at a time.
     *
     * @param  TModel  $record
     * @return array<string, mixed>
     */
    abstract public function rules(Model $record): array;

    /**
     * Tidies what was typed before it is validated, such as spaces in a number.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function prepare(array $input): array
    {
        return $input;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [];
    }

    /**
     * @param  TModel  $record
     * @param  array<string, mixed>  $values  only the fields that were sent, validated
     */
    abstract public function save(Model $record, array $values): void;

    /** @param  TModel  $record */
    abstract public function canView(User $user, Model $record): bool;

    /** @param  TModel  $record */
    abstract public function canUpdate(User $user, Model $record): bool;

    /** @return TModel|null */
    public function find(int|string $id): ?Model
    {
        return ($this->model())::query()->find($id);
    }

    /** @param  TModel  $record */
    public function toArray(Model $record, User $user): array
    {
        return [
            'key' => $this->key(),
            'module' => $this->module(),
            'title' => $this->title(),
            'subtitle' => $this->subtitle(),
            'icon' => $this->icon(),
            'editable' => $this->canUpdate($user, $record),
            'url' => route('module-fields.update', ['block' => $this->key(), 'record' => $record->getKey()]),
            'fields' => array_map(fn (ModuleField $field) => $field->toArray(), $this->fields($record)),
        ];
    }
}
