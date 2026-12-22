<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use Tests\TestCase;

class NeonConnectionTest extends TestCase
{
    public function test_old_clients_send_the_endpoint_as_an_option(): void
    {
        $config = AppServiceProvider::forOldPostgresClient([
            'driver' => 'pgsql', 'sslmode' => 'require',
            'url' => 'postgresql://demo:p%40ss@ep-cool-darkness-123456.ap-southeast-1.aws.neon.tech/neondb?sslmode=require&channel_binding=require',
        ]);

        $this->assertSame("require;options='endpoint=ep-cool-darkness-123456'", $config['sslmode']);
        $this->assertSame(['p@ss', 'neondb', 'demo'], [$config['password'], $config['database'], $config['username']]);
        $this->assertArrayNotHasKey('url', $config);
    }

    public function test_other_servers_are_not_changed(): void
    {
        $config = ['driver' => 'pgsql', 'sslmode' => 'require', 'url' => 'postgresql://demo:x@db.example.com/app'];

        $this->assertSame($config, AppServiceProvider::forOldPostgresClient($config));
    }
}
