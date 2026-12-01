<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs work in transactions that are always rolled back: on the customer's
 * database and on the central one. The eval's sandbox runs its questions in it,
 * and the assistant rehearses an action in it before anybody agrees to it.
 *
 * A deadlock makes InnoDB roll the whole transaction back on its own while
 * Laravel still counts it as open, and with autocommit on every statement after
 * it would land in the real database for good. With autocommit off they open a
 * new transaction instead, which the rollback here takes back.
 *
 * Autocommit is only switched back on after a rollback that worked; doing so
 * with a transaction still open would commit it. A connection that could not
 * roll back is closed instead, and the server throws away what it held.
 *
 * Only the outermost run touches autocommit. Run inside another one (an action
 * rehearsed during an eval, or in a test), switching it back on would commit
 * the outer transaction there and then, and its savepoints with it.
 */
final class RolledBack
{
    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function run(Closure $work): mixed
    {
        $connections = [];

        try {
            foreach (array_unique([DB::getDefaultConnection(), 'central']) as $name) {
                $connection = DB::connection($name);
                $outermost = $connection->transactionLevel() === 0;
                $connection->beginTransaction();
                $connections[] = [$connection, $outermost];

                if ($outermost) {
                    $connection->statement('SET autocommit = 0');
                }
            }

            $result = $work();
        } catch (Throwable $e) {
            self::rollBack($connections, $e);

            throw $e;
        }

        self::rollBack($connections, null);

        return $result;
    }

    /** @param  array<int, array{0: Connection, 1: bool}>  $connections */
    private static function rollBack(array $connections, ?Throwable $in_flight): void
    {
        $failure = null;

        foreach (array_reverse($connections) as [$connection, $outermost]) {
            try {
                $connection->rollBack();

                if ($outermost) {
                    $connection->statement('SET autocommit = 1');
                }
            } catch (Throwable $e) {
                DB::disconnect($connection->getName());
                $failure ??= $e;
            }
        }

        if ($failure !== null && $in_flight === null) {
            throw $failure;
        }

        if ($failure !== null) {
            report($failure);
        }
    }
}
