<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/** An unfinished upload, kept on disk until every piece has arrived. */
class StagedUpload
{
    /** @param  array<string, mixed>  $manifest */
    private function __construct(public readonly string $token, public readonly array $manifest) {}

    /** @param  array<string, mixed>  $manifest */
    public static function create(array $manifest): self
    {
        self::removeOld();
        $token = Str::random(40);
        File::ensureDirectoryExists(self::root()."/$token/files");
        File::put(self::root()."/$token/manifest.json", json_encode($manifest, JSON_THROW_ON_ERROR));

        return new self($token, $manifest);
    }

    public static function find(string $token, int $userId): ?self
    {
        $file = self::root()."/$token/manifest.json";

        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token) || ! is_file($file)) {
            return null;
        }

        $manifest = json_decode(File::get($file), true, flags: JSON_THROW_ON_ERROR);

        return $manifest['user_id'] === $userId ? new self($token, $manifest) : null;
    }

    public function path(int $index): string
    {
        return self::root()."/{$this->token}/files/$index";
    }

    public function expectedSize(int $index): ?int
    {
        return $this->manifest['sizes'][$index] ?? null;
    }

    /**
     * Adds a piece at $offset and returns how many bytes of the file are stored now.
     * A piece that does not continue the file is ignored, so the browser can resume from the returned size.
     *
     * @param  resource  $body
     */
    public function append(int $index, int $offset, $body): int
    {
        $handle = fopen($this->path($index), 'c+b');

        if (! $handle || ! flock($handle, LOCK_EX)) {
            throw new RuntimeException('Could not open the upload file.');
        }

        try {
            $stored = fstat($handle)['size'];

            if ($offset !== $stored) {
                return $stored;
            }

            fseek($handle, $stored);
            $limit = min(config('veltrox.chunk_bytes'), $this->expectedSize($index) - $stored);
            $written = $limit > 0 ? stream_copy_to_stream($body, $handle, $limit) : 0;

            if ($written === false || ! fflush($handle)) {
                ftruncate($handle, $stored);
                throw new RuntimeException('Could not save the upload. Is the disk full?');
            }

            return $stored + $written;
        } finally {
            fclose($handle);
        }
    }

    public function isComplete(): bool
    {
        clearstatcache();

        foreach ($this->manifest['sizes'] as $index => $size) {
            if ($size > 0 && (! is_file($this->path($index)) || filesize($this->path($index)) !== $size)) {
                return false;
            }
        }

        return true;
    }

    public function delete(): void
    {
        File::deleteDirectory(self::root().'/'.$this->token);
    }

    private static function root(): string
    {
        return config('veltrox.sites_path').'/uploads';
    }

    private static function removeOld(): void
    {
        foreach (glob(self::root().'/*', GLOB_ONLYDIR) ?: [] as $directory) {
            if (filemtime($directory) < time() - 86400) {
                File::deleteDirectory($directory);
            }
        }
    }
}
