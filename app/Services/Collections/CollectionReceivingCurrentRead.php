<?php

namespace App\Services\Collections;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Current reads inside a caller-owned claim; never wait behind a reverse lock order. */
final class CollectionReceivingCurrentRead
{
    public static function query($query, bool $current = true)
    {
        return $current && DB::transactionLevel() > 0
            ? $query->lock(DB::connection()->getDriverName() === 'mysql' ? 'FOR UPDATE NOWAIT' : true)
            : $query;
    }

    public static function read(\Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (QueryException $e) {
            if (DB::connection()->getDriverName() === 'mysql' && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213, 3572], true)) {
                throw new CollectionException('receiving_evidence_busy', 409);
            }
            throw $e;
        }
    }

    public static function find(string $model, mixed $id, bool $current = true)
    {
        return self::read(fn () => self::query($model::whereKey($id), $current)->first());
    }
}
