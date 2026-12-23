<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Makes one database an exact copy of another: all or nothing, so a failed copy never damages the last good one. */
class DatabaseCopy
{
    // In this order, because versions belong to projects and members.
    private const TABLES = ['users', 'projects', 'versions'];

    /** @return array<string, int> rows per table */
    public function copy(string $from, string $to): array
    {
        $source = DB::connection($from);
        // Read in one go, so a project that is uploaded right now is copied completely or not at all.
        $rows = $source->transaction(fn () => collect(self::TABLES)->mapWithKeys(fn (string $table) => [
            $table => $source->table($table)->orderBy('id')->get()->map(fn (object $row) => (array) $row),
        ]));

        if ($rows['users']->isEmpty()) {
            throw new RuntimeException('There are no members to copy. Nothing was changed.');
        }

        Artisan::call('migrate', ['--database' => $to, '--force' => true]);
        $target = DB::connection($to);
        $target->transaction(fn () => $this->replace($target, $rows));

        return $rows->map->count()->all();
    }

    /** @param  Collection<string, Collection<int, array<string, mixed>>>  $rows */
    private function replace(Connection $target, Collection $rows): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            $target->table($table)->delete();
        }

        foreach ($rows as $table => $all) {
            $all->chunk(200)->each(fn (Collection $some) => $target->table($table)->insert($some->values()->all()));

            if ($target->table($table)->count() !== $all->count()) {
                throw new RuntimeException("Not all rows of $table arrived.");
            }

            // New rows must continue after the copied numbers. SQLite does this by itself.
            if ($target->getDriverName() === 'pgsql') {
                $target->select("select setval(pg_get_serial_sequence('$table', 'id'), coalesce(max(id), 1), max(id) is not null) from $table");
            }
        }
    }
}
