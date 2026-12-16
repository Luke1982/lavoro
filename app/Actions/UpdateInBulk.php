<?php

namespace App\Actions;

use App\Domain\Signals\Signals;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Writes the same changes onto every record of a selection. Each record is saved
 * through Eloquent, so each keeps its own history; all of them in one transaction
 * and one signal batch, so either every record changes or none does.
 */
final class UpdateInBulk
{
    /**
     * @param  array<string, mixed>  $changes
     * @param  (Closure(Collection<int, Model>): mixed)|null  $also  More work on the same records, in the same transaction.
     */
    public function handle(Builder $records, array $changes, ?Closure $also = null): void
    {
        Signals::asBatch(fn () => DB::transaction(function () use ($records, $changes, $also) {
            $models = $records->get();

            if ($changes !== []) {
                $models->each(fn (Model $model) => $model->update($changes));
            }

            if ($also !== null) {
                $also($models);
            }
        }));
    }
}
