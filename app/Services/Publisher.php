<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

class Publisher
{
    public function __construct(private LiveSites $sites) {}

    /** Turns a complete upload into the live version of a new or existing project. */
    public function publish(StagedUpload $upload, User $user): Project
    {
        $manifest = $upload->manifest;
        $directory = strtolower((string) Str::ulid());
        $slug = $manifest['slug'];
        $previous = $this->sites->current($slug);

        try {
            $this->buildVersion($upload, $directory);

            $project = DB::transaction(function () use ($manifest, $user, $directory, $slug) {
                $project = $manifest['project_id']
                    ? Project::lockForUpdate()->findOrFail($manifest['project_id'])
                    : Project::create(['name' => $manifest['name'], 'slug' => $slug]);

                $version = $project->versions()->create([
                    'user_id' => $user->id,
                    'number' => $project->versions()->max('number') + 1,
                    'directory' => $directory,
                    'main_file' => $manifest['main'],
                    'files_count' => count($manifest['targets']),
                    'size_bytes' => array_sum($manifest['sizes']),
                ]);

                $project->left_out = $manifest['left_out'];
                $this->use($project, $version);

                return $project;
            });
        } catch (Throwable $error) {
            $this->restore($slug, $previous, $directory);
            $this->sites->deleteVersion($directory);

            throw $error;
        }

        $upload->delete();
        $this->removeOldVersions($project);

        return $project;
    }

    public function makeLive(Version $version): void
    {
        $this->change($version->project, fn (Project $project) => $this->use($project, $version));
    }

    /** Takes the link offline. All versions stay on the server. */
    public function disable(Project $project): void
    {
        $this->change($project, function (Project $project) {
            // The place in the project list must not change.
            Project::withoutTimestamps(fn () => $project->update(['disabled_at' => now()]));
            $this->sites->remove($project->slug);
        });
    }

    public function enable(Project $project): void
    {
        $this->change($project, function (Project $project) {
            Project::withoutTimestamps(fn () => $project->update(['disabled_at' => null]));
            $this->sites->point($project->slug, $project->liveVersion->directory);
        });
    }

    public function delete(Project $project): void
    {
        $directories = $project->versions()->pluck('directory');
        $project->delete();
        $this->sites->remove($project->slug);
        $directories->each(fn ($directory) => $this->sites->deleteVersion($directory));
    }

    /** A disabled project stays offline. The version is shown as soon as the project is enabled. */
    private function use(Project $project, Version $version): void
    {
        $project->update(['live_version_id' => $version->id]);

        if (! $project->isDisabled()) {
            $this->sites->point($project->slug, $version->directory);
        }
    }

    /** Changes the database and the link together, or neither. */
    private function change(Project $project, Closure $change): void
    {
        $previous = $this->sites->current($project->slug);

        try {
            DB::transaction(fn () => $change(Project::lockForUpdate()->findOrFail($project->id)));
        } catch (Throwable $error) {
            $previous ? $this->sites->point($project->slug, $previous) : $this->sites->remove($project->slug);

            throw $error;
        }
    }

    private function buildVersion(StagedUpload $upload, string $directory): void
    {
        $manifest = $upload->manifest;
        $root = $this->sites->versionPath($directory);
        File::ensureDirectoryExists($root);

        foreach ($manifest['targets'] as $index => $target) {
            File::ensureDirectoryExists(dirname("$root/$target"));

            // Empty files are never sent by the browser.
            is_file($upload->path($index)) ? File::move($upload->path($index), "$root/$target") : touch("$root/$target");
        }

        if ($manifest['redirect']) {
            $address = implode('/', array_map('rawurlencode', explode('/', $manifest['redirect'])));
            File::put("$root/index.html", '<!doctype html><meta charset="utf-8"><title>Opening…</title><meta http-equiv="refresh" content="0; url='.$address.'">');
        }

        $this->updateLinksToMainPage(dirname("$root/{$manifest['index']}"), basename($manifest['main']));
    }

    /** After court-final.html became index.html, links to it from pages in the same folder must follow. */
    private function updateLinksToMainPage(string $folder, string $oldName): void
    {
        if ($oldName === 'index.html') {
            return;
        }

        $names = implode('|', array_unique([preg_quote($oldName, '~'), preg_quote(rawurlencode($oldName), '~')]));

        foreach (glob(addcslashes($folder, '[]{}*?').'/*.{html,htm}', GLOB_BRACE) ?: [] as $page) {
            $changed = preg_replace('~(\b(?:href|action)\s*=\s*["\'](?:\./)?)(?:'.$names.')(?=["\'#?])~i', '${1}index.html', File::get($page), -1, $count);

            if ($changed !== null && $count > 0) {
                File::put($page, $changed);
            }
        }
    }

    private function restore(string $slug, ?string $previous, string $failed): void
    {
        if ($this->sites->current($slug) === $failed || $this->sites->current($slug) === null) {
            $previous ? $this->sites->point($slug, $previous) : $this->sites->remove($slug);
        }
    }

    private function removeOldVersions(Project $project): void
    {
        $project->versions()
            ->whereKeyNot($project->live_version_id)
            ->orderByDesc('number')
            ->get()
            ->skip(max(0, config('veltrox.keep_versions') - 1))
            ->each(function (Version $version) {
                $version->delete();
                $this->sites->deleteVersion($version->directory);
            });
    }
}
