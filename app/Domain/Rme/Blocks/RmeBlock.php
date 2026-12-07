<?php

namespace App\Domain\Rme\Blocks;

use App\Domain\ModuleFields\ModuleBlock;
use App\Domain\Rme\Gateways;
use App\Models\Rme\RmeSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What the RME blocks share: seen by whoever may see RME and the record, changed
 * by whoever may manage RME and see the record. Each keeps its fields in a table of
 * the module beside the record's own, one row per record at most.
 *
 * @template TModel of Model
 *
 * @extends ModuleBlock<TModel>
 */
abstract class RmeBlock extends ModuleBlock
{
    public const CHARACTERS = '/^[A-Za-z0-9 ()\-,.\'_*]*$/';

    public const CHARACTERS_MESSAGE = 'RME neemt alleen letters, cijfers, spaties en ( ) - , . \' _ * aan.';

    /** @return class-string<Model> */
    abstract protected function table(): string;

    public function module(): string
    {
        return 'rme';
    }

    public function title(): string
    {
        return 'RME (RDW)';
    }

    public function icon(): string
    {
        return 'Gauge';
    }

    public function canView(User $user, Model $record): bool
    {
        return $user->can('view', RmeSetting::class) && $user->can('view', $record);
    }

    public function canUpdate(User $user, Model $record): bool
    {
        return $user->can('manage', RmeSetting::class) && $user->can('view', $record);
    }

    protected function row(Model $record): ?Model
    {
        return ($this->table())::query()->where($record->getForeignKey(), $record->getKey())->first();
    }

    /** The record's row, or a new one that is not saved yet. */
    protected function rowOrNew(Model $record): Model
    {
        return $this->row($record) ?? new ($this->table())([$record->getForeignKey() => $record->getKey()]);
    }

    /** Saves the row, or removes it once it holds nothing worth keeping. */
    protected function saveOrRemove(Model $row, bool $empty): void
    {
        if (!$empty) {
            $row->save();
        } elseif ($row->exists) {
            $row->delete();
        }
    }

    /** What the chosen way to RME lets $field hold; $column when it does not limit it. */
    protected function max(string $field, int $column): int
    {
        return min($column, Gateways::max(RmeSetting::current(), $field) ?? $column);
    }
}
