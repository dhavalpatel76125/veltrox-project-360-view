<?php

namespace App\Services;

/**
 * Remembers the files that the team unticked, for the next folder of the same project.
 * "src/" is a whole folder, also for files that are added to it later. "old.html" is one file.
 */
class LeftOutFiles
{
    private const LIMIT = 3000;

    /**
     * What to untick in a new folder. The main page is never left out.
     *
     * @param  array{accepted: array<int, array{index: int, path: string, size: int}>, candidates: array<int, string>, main: string}  $folder
     * @param  array<int, string>  $remembered
     * @return array{main: string, left_out: array<int, int>}
     */
    public static function apply(array $folder, array $remembered): array
    {
        $remembered = array_flip($remembered);
        $isLeftOut = fn (string $path) => array_intersect_key(array_flip(self::places($path)), $remembered) !== [];

        $main = collect($folder['candidates'])->first(fn ($path) => ! $isLeftOut($path)) ?? $folder['main'];
        $remembered = array_diff_key($remembered, array_flip(self::places($main)));

        $isLeftOut = fn (string $path) => array_intersect_key(array_flip(self::places($path)), $remembered) !== [];
        $leftOut = array_filter($folder['accepted'], fn ($file) => $isLeftOut($file['path']));

        return ['main' => $main, 'left_out' => array_column($leftOut, 'index')];
    }

    /**
     * @param  array<int, array{index: int, path: string, size: int}>  $files  all files of the folder that could go online
     * @param  array<int, int>  $leftOut  index => anything
     * @param  array<int, string>  $before  what was remembered until now
     * @return array<int, string>
     */
    public static function remember(array $files, array $leftOut, array $before): array
    {
        $online = $seen = $places = [];

        foreach ($files as $file) {
            $seen += array_flip(self::places($file['path']));
            if (! isset($leftOut[$file['index']])) {
                $online += array_flip(self::places($file['path']));
            }
        }

        foreach ($files as $file) {
            if (isset($leftOut[$file['index']])) {
                // The highest folder with nothing online, or else only the file.
                $places[] = collect(self::places($file['path']))->first(fn ($place) => ! isset($online[$place]));
            }
        }

        // Not in this folder, so nobody ticked it again. It may come back next time.
        $missing = array_filter($before, fn ($place) => ! isset($seen[$place]));

        return array_slice(array_values(array_unique([...$places, ...$missing])), 0, self::LIMIT);
    }

    /** @return array<int, string> "a/b/c.js" gives "a/", "a/b/" and "a/b/c.js" */
    private static function places(string $path): array
    {
        $places = [];
        for ($end = strpos($path, '/'); $end !== false; $end = strpos($path, '/', $end + 1)) {
            $places[] = substr($path, 0, $end + 1);
        }

        return [...$places, $path];
    }
}
