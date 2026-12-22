<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;

/** live/{slug} is a link to versions/{directory}. The web server only reads live/. */
class LiveSites
{
    public function versionPath(string $directory): string
    {
        return config('veltrox.sites_path').'/versions/'.$directory;
    }

    public function point(string $slug, string $directory): void
    {
        $link = $this->linkPath($slug);
        File::ensureDirectoryExists(dirname($link));

        if (PHP_OS_FAMILY === 'Windows') {
            $this->remove($slug);
            File::link($this->native($this->versionPath($directory)), $this->native($link));
        } else {
            // Rename swaps the link in one step, so visitors never see a missing page.
            $temporary = $link.'.'.bin2hex(random_bytes(6));
            symlink('../versions/'.$directory, $temporary);
            rename($temporary, $link);
        }

        clearstatcache();

        if ($this->current($slug) !== $directory) {
            throw new RuntimeException("Could not put $slug online.");
        }
    }

    /** Directory name of the version that is online now. */
    public function current(string $slug): ?string
    {
        $target = @readlink($this->linkPath($slug));

        return $target ? basename(str_replace('\\', '/', $target)) : null;
    }

    public function remove(string $slug): void
    {
        if ($this->current($slug) === null) {
            return;
        }

        $link = $this->linkPath($slug);
        PHP_OS_FAMILY === 'Windows' ? rmdir($link) : unlink($link);
        clearstatcache();
    }

    public function deleteVersion(string $directory): void
    {
        File::deleteDirectory($this->versionPath($directory));
    }

    private function linkPath(string $slug): string
    {
        return config('veltrox.sites_path').'/live/'.$slug;
    }

    private function native(string $path): string
    {
        return str_replace('/', DIRECTORY_SEPARATOR, $path);
    }
}
