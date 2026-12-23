<?php

namespace App\Console\Commands;

use App\Services\DatabaseCopy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NeonRestore extends Command
{
    protected $signature = 'neon:restore {--replace : Replace the data that is on this server now}';

    protected $description = 'Copy the database from Neon to this server';

    public function handle(DatabaseCopy $database): int
    {
        $file = config('database.connections.sqlite.database');

        if ($file !== ':memory:' && ! is_file($file)) {
            touch($file);
            chmod($file, 0600); // It holds the logins, so only the website may read it.
        }

        if (! $this->option('replace') && Schema::connection('sqlite')->hasTable('users') && DB::connection('sqlite')->table('users')->exists()) {
            $this->error('There is already data on this server. To replace it with the data from Neon, add --replace');

            return self::FAILURE;
        }

        $rows = $database->copy('pgsql', 'sqlite');
        $this->info("Copied from Neon: {$rows['users']} members, {$rows['projects']} projects, {$rows['versions']} versions.");

        return self::SUCCESS;
    }
}
