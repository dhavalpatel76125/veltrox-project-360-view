<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    protected string $sites;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->sites = str_replace('\\', '/', sys_get_temp_dir()).'/veltrox-test-'.bin2hex(random_bytes(6));
        config(['veltrox.sites_path' => $this->sites, 'veltrox.projects_url' => 'https://veltroxprojects.com']);
    }

    protected function tearDown(): void
    {
        // Links first, so deleting the folder never follows them.
        foreach (glob($this->sites.'/live/*') ?: [] as $link) {
            PHP_OS_FAMILY === 'Windows' ? @rmdir($link) : @unlink($link);
        }
        File::deleteDirectory($this->sites);
        parent::tearDown();
    }
}
