<?php

namespace App\Core\Database;

use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

class TransactionManager
{
    /**
     * Jalankan operasi bisnis atomik di dalam satu transaksi database.
     *
     * @template T
     * @param Closure(): T $callback
     * @param int $attempts
     * @return T
     * @throws Throwable
     */
    public function run(Closure $callback, int $attempts = 3): mixed
    {
        return DB::transaction(function () use ($callback) {
            return $callback();
        }, $attempts);
    }
}
