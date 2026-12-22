<?php

namespace App\Services;

/**
 * Decides, from file names and sizes only, which files of a chosen folder go online
 * and which HTML file is the main page.
 */
class FolderInspector
{
    /**
     * @param  array<int, array{path: string, size: int}>  $files
     * @return array{folder: string, accepted: array<int, array{index: int, path: string, size: int}>, skipped: array<int, string>, size: int, candidates: array<int, string>, main: ?string, needs_choice: bool}
     */
    public function inspect(array $files): array
    {
        $paths = array_map(fn ($file) => ltrim(preg_replace('#^\./#', '', $file['path']), '/'), $files);
        $folder = $this->commonFolder($paths);
        $accepted = $skipped = [];

        foreach ($paths as $index => $path) {
            $relative = $folder === '' ? $path : substr($path, strlen($folder) + 1);

            if ($this->isPublishable($relative)) {
                $accepted[] = ['index' => $index, 'path' => $relative, 'size' => (int) $files[$index]['size']];
            } else {
                $skipped[] = $relative;
            }
        }

        [$candidates, $main, $needsChoice] = $this->findMainPage($accepted);

        return [
            'folder' => $folder !== '' ? $folder : pathinfo($main ?? '', PATHINFO_FILENAME),
            'accepted' => $accepted,
            'skipped' => $skipped,
            'size' => array_sum(array_column($accepted, 'size')),
            'candidates' => $candidates,
            'main' => $main,
            'needs_choice' => $needsChoice,
        ];
    }

    /**
     * Where each accepted file must be stored so that the main page ends up as /index.html.
     *
     * @param  array<int, array{index: int, path: string, size: int}>  $accepted
     * @return array{targets: array<int, string>, main: string, redirect: ?string}
     */
    public function layout(array $accepted, string $main): array
    {
        $base = dirname($main) === '.' ? '' : dirname($main).'/';
        $onlyInsideBase = collect($accepted)->every(fn ($file) => str_starts_with($file['path'], $base));
        $strip = $onlyInsideBase ? strlen($base) : 0;
        $target = substr($base, $strip).'index.html';
        $targets = [];

        foreach ($accepted as $file) {
            $targets[$file['index']] = $file['path'] === $main ? $target : substr($file['path'], $strip);
        }

        // Main page in a subfolder that also uses files outside it: keep the folders, open them from the root.
        return ['targets' => $targets, 'main' => $target, 'redirect' => $target === 'index.html' ? null : $target];
    }

    /** @param  array<int, string>  $paths */
    private function commonFolder(array $paths): string
    {
        $first = strstr($paths[0] ?? '', '/', true) ?: '';

        foreach ($paths as $path) {
            if ($first === '' || ! str_starts_with($path, $first.'/')) {
                return '';
            }
        }

        return $first;
    }

    private function isPublishable(string $path): bool
    {
        if ($path === '' || strlen($path) > 240 || ! mb_check_encoding($path, 'UTF-8') || preg_match('/[\x00-\x1F\x7F\\\\:*?"<>|]/', $path)) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment[0] === '.' || strtolower($segment) === 'node_modules') {
                return false;
            }
        }

        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), config('veltrox.allowed_extensions'), true);
    }

    /**
     * @param  array<int, array{index: int, path: string, size: int}>  $accepted
     * @return array{0: array<int, string>, 1: ?string, 2: bool}
     */
    private function findMainPage(array $accepted): array
    {
        $html = collect($accepted)->filter(fn ($file) => preg_match('/\.html?$/i', $file['path']));

        if ($html->isEmpty()) {
            return [[], null, false];
        }

        $depth = fn ($file) => substr_count($file['path'], '/');
        $isIndex = fn ($file) => preg_match('#(^|/)index\.html?$#i', $file['path']) === 1;
        $top = $html->filter(fn ($file) => $depth($file) === $html->min($depth));

        $index = $top->filter($isIndex)->sortBy(fn ($file) => basename($file['path']) === 'index.html' ? 0 : 1);
        if ($index->isNotEmpty()) {
            // Two folders at the same level can each hold an index.html.
            $folders = $index->unique(fn ($file) => dirname($file['path']))->values();

            return [$folders->pluck('path')->all(), $folders[0]['path'], $folders->count() > 1];
        }

        $deeper = $html->filter(fn ($file) => $isIndex($file) && $depth($file) > $html->min($depth));
        $candidates = $top->sortByDesc('size')->concat($deeper->sortBy($depth))->pluck('path')->take(20)->values()->all();

        return [$candidates, $candidates[0], count($candidates) > 1];
    }
}
