<?php

namespace App\Services;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Keeps answers from the database on this server until a member, project or version changes.
 * Neon is far away and sleeps after a few quiet minutes, so asking it on every page is slow.
 *
 * AppServiceProvider calls forget() for every change made through the models. A change made directly
 * in the Neon console shows up after a day, or at once after "php artisan cache:clear remembered".
 */
class Remembered
{
    private const SECONDS = 86400;

    /** @param  Closure(): mixed  $ask */
    public static function get(string $key, Closure $ask): mixed
    {
        try {
            // "optimize" writes a new config file after every update, so old answers never meet new code.
            $release = @filemtime(app()->getCachedConfigPath()) ?: 0;
            $round = self::store()->rememberForever('round', fn () => Str::random(16));
            $key = "$round:$release:$key";

            if (($answer = self::store()->get($key)) !== null) {
                return $answer;
            }
        } catch (Throwable $error) {
            self::warn($error);

            return $ask();
        }

        $answer = $ask();
        self::try(fn () => self::store()->put($key, $answer, self::SECONDS));

        return $answer;
    }

    /** Waits until the change is really saved, so nobody can store the old answer again in between. */
    public static function forget(): void
    {
        DB::afterCommit(fn () => self::try(function () {
            self::store()->flush();
            self::store()->forever('round', Str::random(16));
        }));
    }

    /** When the files cannot be used, for example because root made them, pages are slower but still work. */
    private static function try(Closure $action): void
    {
        try {
            $action();
        } catch (Throwable $error) {
            self::warn($error);
        }
    }

    /** Not report(): that asks who is logged in, which would end up here again. */
    private static function warn(Throwable $error): void
    {
        Log::warning('Remembered answers cannot be used: '.$error->getMessage());
    }

    private static function store(): Repository
    {
        return Cache::store('remembered');
    }
}
