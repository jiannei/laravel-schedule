<?php

namespace Jiannei\Schedule\Laravel\Tests;

use Jiannei\Schedule\Laravel\Providers\LaravelServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [LaravelServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]);
        $app['config']->set('cache.default', 'array');
    }

    protected function createSchedulesTable(): void
    {
        $migration = require __DIR__.'/../database/migrations/create_schedules_table.php.stub';
        $migration->up();
    }
}
