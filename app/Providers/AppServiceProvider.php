<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        if (defined('PGSQL_LIBPQ_VERSION') && version_compare(PGSQL_LIBPQ_VERSION, '14', '<')) {
            config(['database.connections.pgsql' => self::forOldPostgresClient(config('database.connections.pgsql'))]);
        }
    }

    /**
     * Neon finds the database by the host name in the TLS handshake. Postgres clients before 14 (XAMPP has 11)
     * do not send it, so the endpoint is passed as an option. See https://neon.com/docs/connect/connection-errors
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public static function forOldPostgresClient(array $config): array
    {
        $parsed = (new ConfigurationUrlParser)->parseConfiguration($config);
        $host = (string) ($parsed['host'] ?? '');

        if (! str_ends_with($host, '.neon.tech')) {
            return $config;
        }

        $parsed['sslmode'] .= ";options='endpoint=".strstr($host, '.', true)."'";

        return $parsed;
    }
}
