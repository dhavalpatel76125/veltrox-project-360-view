<?php

namespace Tests\Unit;

use App\Services\LeftOutFiles;
use PHPUnit\Framework\TestCase;

class LeftOutFilesTest extends TestCase
{
    private function files(string ...$paths): array
    {
        return array_map(fn ($path, $index) => ['index' => $index, 'path' => $path, 'size' => 1], $paths, array_keys($paths));
    }

    private function remember(array $paths, array $leftOut, array $before = []): array
    {
        $indexes = array_keys(array_intersect($paths, $leftOut));

        return LeftOutFiles::remember($this->files(...$paths), array_flip($indexes), $before);
    }

    private function apply(array $paths, array $remembered, ?array $candidates = null): array
    {
        $candidates ??= ['index.html'];
        $result = LeftOutFiles::apply(['accepted' => $this->files(...$paths), 'candidates' => $candidates, 'main' => $candidates[0]], $remembered);

        return [$result['main'], array_map(fn ($index) => $paths[$index], $result['left_out'])];
    }

    public function test_a_whole_folder_is_remembered_as_a_folder(): void
    {
        $paths = ['index.html', 'src/a.js', 'src/deep/b.js', 'img/old/x.png', 'img/logo.png'];

        $this->assertSame(['src/'], $this->remember($paths, ['src/a.js', 'src/deep/b.js']));
        $this->assertSame(['src/deep/', 'img/old/'], $this->remember($paths, ['src/deep/b.js', 'img/old/x.png']));
        $this->assertSame(['img/logo.png'], $this->remember($paths, ['img/logo.png']));
        $this->assertSame([], $this->remember($paths, []));
    }

    public function test_ticking_again_forgets_and_missing_files_stay_remembered(): void
    {
        $this->assertSame([], $this->remember(['index.html', 'src/a.js'], [], ['src/']));
        $this->assertSame(['src/'], $this->remember(['index.html'], [], ['src/']));
        $this->assertSame(['old.html', 'src/'], $this->remember(['index.html', 'old.html'], ['old.html'], ['src/', 'old.html']));
        $this->assertSame(['src/b.js'], $this->remember(['index.html', 'src/a.js', 'src/b.js'], ['src/b.js'], ['src/']));
    }

    public function test_new_files_in_a_left_out_folder_are_left_out_too(): void
    {
        $paths = ['index.html', 'src/new.js', 'src2/a.js', 'old.html', 'pages/old.html'];

        $this->assertSame(['index.html', ['src/new.js', 'old.html']], $this->apply($paths, ['src/', 'old.html', 'gone.css']));
        $this->assertSame(['index.html', []], $this->apply($paths, []));
    }

    public function test_the_main_page_is_never_left_out(): void
    {
        // Another possible main page is used first.
        $this->assertSame(['b.html', ['a.html']], $this->apply(['a.html', 'b.html'], ['a.html'], ['a.html', 'b.html']));
        $this->assertSame(['a.html', []], $this->apply(['a.html'], ['a.html'], ['a.html']));
        $this->assertSame(['src/index.html', ['x.css']], $this->apply(['src/index.html', 'src/a.js', 'x.css'], ['src/', 'x.css'], ['src/index.html']));
    }
}
