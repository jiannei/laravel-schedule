<?php

/*
 * This file is part of the jiannei/laravel-schedule.
 *
 * (c) jiannei <longjian.huang@foxmail.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Schedule\Laravel\Providers;

use Cron\CronExpression;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Jiannei\Schedule\Laravel\ScheduleRegistrar;
use RuntimeException;

class LaravelServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->extendValidationRules();

        $this->setupConfig();

        if ($this->app->runningInConsole()) {
            $this->setupMigration();

            $this->callAfterResolving(Schedule::class, function ($schedule) {
                $this->schedule($schedule);
            });
        }
    }

    protected function extendValidationRules(): void
    {
        Validator::extend('cron_expression', static function ($attribute, $value): bool {
            if (! is_string($value)) {
                return false;
            }

            try {
                // schedule:list needs a real next occurrence, even for syntactically valid dates.
                (new CronExpression($value))->getNextRunDate();

                return true;
            } catch (InvalidArgumentException|RuntimeException) {
                return false;
            }
        });
    }

    protected function setupConfig(): void
    {
        $configPath = dirname(__DIR__, 2).'/config/schedule.php';

        if ($this->app->runningInConsole()) {
            $this->publishes([$configPath => config_path('schedule.php')], 'schedule');
        }

        $this->mergeConfigFrom($configPath, 'schedule');
    }

    protected function setupMigration(): void
    {
        $this->publishes([
            __DIR__.'/../../database/migrations/create_schedules_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_create_schedules_table.php'),
        ], 'migrations');
    }

    protected function schedule(Schedule $schedule): void
    {
        $model = $this->app->make(Config::get('schedule.model'));

        try {
            if (! $model->getConnection()->getSchemaBuilder()->hasTable($model->getTable())) {
                Log::warning('Schedule table not found. Run the migration.', ['table' => $model->getTable()]);

                return;
            }

            $tasks = $model->active()->get();
        } catch (QueryException $exception) {
            Log::error('Failed to load scheduled tasks.', ['exception' => $exception]);

            return;
        }

        if ($tasks->isEmpty()) {
            return;
        }

        $registrar = new ScheduleRegistrar($this->app->make(Kernel::class)->all());
        foreach ($tasks as $task) {
            $registrar->register($schedule, $task);
        }
    }
}
