<?php

namespace App\Console\Commands;

use App\Services\DatabaseCopy;
use Illuminate\Console\Command;

class NeonBackup extends Command
{
    protected $signature = 'neon:backup';

    protected $description = 'Copy the database of this server to Neon (cron does this every 12 hours)';

    public function handle(DatabaseCopy $database): int
    {
        // Otherwise an old file on this server could replace newer data in Neon.
        if (config('database.default') !== 'sqlite') {
            $this->error('This server still works directly on Neon, so there is nothing to back up.');

            return self::FAILURE;
        }

        $rows = $database->copy('sqlite', 'pgsql');
        $this->info(now()->toDateTimeString()." Copied to Neon: {$rows['users']} members, {$rows['projects']} projects, {$rows['versions']} versions.");

        return self::SUCCESS;
    }
}
