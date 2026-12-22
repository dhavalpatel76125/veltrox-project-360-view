<?php

namespace Tests\Unit;

use App\Services\FolderInspector;
use Tests\TestCase;

class FolderInspectorTest extends TestCase
{
    private function inspect(array $paths): array
    {
        return (new FolderInspector)->inspect(array_map(
            fn ($path, $size) => is_int($path) ? ['path' => $size, 'size' => 10] : ['path' => $path, 'size' => $size],
            array_keys($paths), $paths,
        ));
    }

    private function targets(array $result): array
    {
        return array_values((new FolderInspector)->layout($result['accepted'], $result['main'])['targets']);
    }

    public function test_index_html_is_the_main_page(): void
    {
        $result = $this->inspect(['club/about.html' => 900, 'club/index.html' => 10, 'club/css/a.css' => 5]);

        $this->assertSame('club', $result['folder']);
        $this->assertSame('index.html', $result['main']);
        $this->assertFalse($result['needs_choice']);
        $this->assertSame(915, $result['size']);
    }

    public function test_one_other_html_file_becomes_index_html(): void
    {
        $result = $this->inspect(['club/court-final.html', 'club/images/a.webp']);

        $this->assertSame('court-final.html', $result['main']);
        $this->assertFalse($result['needs_choice']);
        $this->assertSame(['index.html', 'images/a.webp'], $this->targets($result));
    }

    public function test_index_with_other_spelling_is_renamed(): void
    {
        foreach (['Index.HTML', 'index.htm'] as $name) {
            $result = $this->inspect(["club/$name", 'club/other.html']);
            $this->assertSame($name, $result['main']);
            $this->assertFalse($result['needs_choice']);
            $this->assertSame(['index.html', 'other.html'], $this->targets($result));
        }
    }

    public function test_two_html_files_without_index_need_a_choice_and_the_biggest_is_first(): void
    {
        $result = $this->inspect(['club/a.html' => 10, 'club/b.html' => 500]);

        $this->assertTrue($result['needs_choice']);
        $this->assertSame(['b.html', 'a.html'], $result['candidates']);
        $this->assertSame('b.html', $result['main']);
    }

    public function test_an_index_in_a_deeper_folder_is_offered_too(): void
    {
        $result = $this->inspect(['club/notes.html', 'club/dist/index.html', 'club/dist/app.js']);

        $this->assertTrue($result['needs_choice']);
        $this->assertSame(['notes.html', 'dist/index.html'], $result['candidates']);
    }

    public function test_an_extra_wrapper_folder_is_removed(): void
    {
        $result = $this->inspect(['club/site/index.html', 'club/site/js/a.js', 'club/readme.md']);

        $this->assertSame(['index.html', 'js/a.js'], $this->targets($result));
    }

    public function test_main_page_that_uses_files_outside_its_folder_keeps_the_folders(): void
    {
        $result = $this->inspect(['club/pages/court.html', 'club/images/a.png']);
        $layout = (new FolderInspector)->layout($result['accepted'], $result['main']);

        $this->assertSame(['pages/index.html', 'images/a.png'], array_values($layout['targets']));
        $this->assertSame('pages/index.html', $layout['redirect']);
    }

    public function test_hidden_server_and_dangerous_files_are_skipped(): void
    {
        $bad = ['club/.git/config', 'club/.env', 'club/.htaccess', 'club/shell.php', 'club/x.PHP', 'club/run.exe', 'club/README', 'club/node_modules/a/index.html',
            'club/../../evil.html', 'club/a/../b.html', 'club//b.html', "club/a\0.html", 'club/a\\b.html', 'club/c:d.html', 'club/shell.php.'];
        $result = $this->inspect(['club/index.html', ...$bad]);

        $this->assertCount(1, $result['accepted']);
        $this->assertCount(count($bad), $result['skipped']);
    }

    public function test_a_single_file_and_a_folder_without_html(): void
    {
        $this->assertSame('court', $this->inspect(['court.html'])['folder']);
        $this->assertNull($this->inspect(['club/a.png'])['main']);
    }

    public function test_dropped_folder_paths_with_leading_slash_or_dot(): void
    {
        foreach (['/club/index.html', './club/index.html'] as $path) {
            $result = $this->inspect([$path]);
            $this->assertSame(['club', 'index.html'], [$result['folder'], $result['main']]);
        }
    }
}
