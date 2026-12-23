<?php

namespace App\Providers;

use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Remembered;
use App\Services\RememberedUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Auth::provider('remembered', fn ($app, array $config) => new RememberedUsers($app['hash'], $config['model']));
        foreach ([User::class, Project::class, Version::class] as $model) {
            $model::saved(fn () => Remembered::forget());
            $model::deleted(fn () => Remembered::forget());
        }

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
