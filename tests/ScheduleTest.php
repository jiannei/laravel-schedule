<?php

/*
 * This file is part of the jiannei/laravel-schedule.
 *
 * (c) jiannei <longjian.huang@foxmail.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Jiannei\Schedule\Laravel\Models\Schedule as Task;

function createTask(array $attributes = []): Task
{
    return Task::create(array_replace([
        'command' => 'list',
        'description' => 'available commands',
        'timezone' => 'Asia/Shanghai',
        'expression' => '* * * * *',
        'active' => true,
    ], $attributes));
}

it('loads only active tasks using the configured table and environment', function () {
    config(['schedule.table' => 'scheduled_commands']);
    $this->createSchedulesTable();
    createTask(['active' => false]);
    createTask(['environments' => ['production', 'staging']]);
    createTask(['description' => 'testing only', 'environments' => ['testing']]);

    $schedule = app(Schedule::class);
    expect($schedule->events())->toHaveCount(2)
        ->and($schedule->events()[0]->runsInEnvironment('production'))->toBeTrue()
        ->and($schedule->events()[0]->runsInEnvironment('testing'))->toBeFalse()
        ->and($schedule->dueEvents($this->app)->pluck('description')->all())->toBe(['testing only']);
});

it('maps scheduling options and output settings', function () {
    $this->createSchedulesTable();
    createTask([
        'expression' => '*/10 * * * *',
        'without_overlapping' => 15,
        'on_one_server' => true,
        'in_background' => true,
        'in_maintenance_mode' => true,
        'output_file_path' => 'reports.log',
        'output_append' => true,
        'output_email' => 'ops@example.com',
        'output_email_on_failure' => true,
    ]);
    $event = app(Schedule::class)->events()[0];

    expect($event->expression)->toBe('*/10 * * * *')
        ->and($event->timezone)->toBe('Asia/Shanghai')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(15)
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->runInBackground)->toBeTrue()
        ->and($event->runsInMaintenanceMode())->toBeTrue()
        ->and($event->output)->toBe(storage_path('logs/reports.log'))
        ->and($event->shouldAppendOutput)->toBeTrue();
});

it('skips invalid records and keeps the next task due', function (array $invalid) {
    $this->createSchedulesTable();
    Log::spy();
    $bad = createTask($invalid);
    createTask(['description' => 'valid']);

    $schedule = app(Schedule::class);
    expect($schedule->events())->toHaveCount(1)
        ->and($schedule->dueEvents($this->app)->sole()->description)->toBe('valid');
    Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $context['schedule_id'] === $bad->id)->once();
})->with([
    'impossible date' => [['expression' => '0 0 31 2 *']],
    'invalid cron' => [['expression' => 'invalid']],
    'invalid timezone' => [['timezone' => 'Invalid/Zone']],
    'unknown Artisan command' => [['command' => 'missing:task']],
    'embedded arguments' => [['command' => 'list --raw']],
    'option not in signature' => [['parameters' => ['--unknown-option']]],
    'non-list arguments' => [['parameters' => ['--format' => 'json']]],
    'nested arguments' => [['parameters' => [['nested']]]],
    'string arguments' => [['parameters' => '--raw']],
    'null byte' => [['parameters' => ["abc\0def"]]],
    'bad environments' => [['environments' => [123]]],
    'relative path' => [['output_file_path' => '../reports.log']],
    'absolute path' => [['output_file_path' => '/tmp/reports.log']],
    'invalid email' => [['output_email' => 'invalid']],
]);

it('rejects malformed JSON without broadening the allowed environments', function () {
    $this->createSchedulesTable();
    $task = createTask();
    DB::table('schedules')->where('id', $task->id)->update(['environments' => '{']);
    expect(app(Schedule::class)->events())->toBeEmpty();
});

it('schedules registered Artisan commands without extra configuration', function () {
    $this->createSchedulesTable();
    createTask(['command' => 'help']);

    expect(app(Schedule::class)->dueEvents($this->app)->sole()->command)->toEndWith(' help');
});

it('quotes each argument including options as a single shell token', function () {
    $this->createSchedulesTable();
    $args = ["team's reports", '--format=a b & c', '--raw'];
    createTask(['parameters' => $args]);
    $command = app(Schedule::class)->events()[0]->command;
    expect($command)->toEndWith(' list '.implode(' ', array_map('escapeshellarg', $args)));
});

it('allows migrations before the table exists', function () {
    Log::spy();
    expect(app(Schedule::class)->events())->toBeEmpty();
    Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $context['table'] === 'schedules')->once();
    Log::shouldNotHaveReceived('error');
});

it('reports a broken schema instead of silently losing tasks', function () {
    DB::statement('CREATE TABLE schedules (id INTEGER PRIMARY KEY)');
    Log::spy();
    expect(app(Schedule::class)->events())->toBeEmpty();
    Log::shouldHaveReceived('error')->once();
});

it('keeps native schedules independent of inactive database rows', function () {
    $this->createSchedulesTable();
    DB::table('schedules')->insert([
        'command' => 'list',
        'expression' => '* * * * *',
        'timezone' => 'UTC',
    ]);
    $schedule = app(Schedule::class);
    $native = $schedule->command('help')->everyMinute();
    expect($schedule->dueEvents($this->app)->sole())->toBe($native);
});

it('makes the cron validator available to the host application', function () {
    $valid = fn ($value) => Validator::make(['cron' => $value], ['cron' => 'cron_expression'])->passes();
    expect($valid('*/10 * * * *'))->toBeTrue()
        ->and($valid('invalid'))->toBeFalse()
        ->and($valid(['invalid']))->toBeFalse();
});

it('lists and runs a valid Artisan command alongside an invalid schedule', function () {
    $this->createSchedulesTable();
    $filename = 'schedule-'.bin2hex(random_bytes(8)).'.log';
    config(['schedule.output.path' => sys_get_temp_dir()]);
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$filename;
    createTask(['expression' => '0 0 31 2 *']);
    createTask(['parameters' => ['--format=json'], 'output_file_path' => $filename]);

    try {
        $this->artisan('schedule:list --json')->expectsOutputToContain('available commands')->assertSuccessful();
        $this->artisan('schedule:run')->assertSuccessful();
        $contents = file_get_contents($path);
        expect(app(Schedule::class)->events()[0]->exitCode)->toBe(0, substr($contents, 0, 900));
        $output = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        expect(array_column($output['commands'], 'name'))->toContain('schedule:run');
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

it('rejects symbolic links inside the output directory', function () {
    $this->createSchedulesTable();
    $filename = 'schedule-'.bin2hex(random_bytes(8)).'.log';
    config(['schedule.output.path' => sys_get_temp_dir()]);
    $link = sys_get_temp_dir().DIRECTORY_SEPARATOR.$filename;
    symlink(__FILE__, $link);

    try {
        createTask(['output_file_path' => $filename]);
        expect(app(Schedule::class)->events())->toBeEmpty();
    } finally {
        unlink($link);
    }
});

it('checks required arguments and isolates failures in custom hook registration', function () {
    $this->createSchedulesTable();
    $command = new class extends Command
    {
        protected $signature = 'reports:send {recipient}';

        public function when($event, Task $task): Closure
        {
            if ($task->description === 'broken hook') {
                throw new RuntimeException('Hook registration failed.');
            }

            return fn () => $task->description === 'allowed';
        }
    };
    $this->app->make(Kernel::class)->registerCommand($command);
    Log::spy();
    createTask(['command' => 'reports:send']);
    foreach (['broken hook', 'filtered', 'allowed'] as $description) {
        createTask(['command' => 'reports:send', 'description' => $description, 'parameters' => ['team']]);
    }

    $schedule = app(Schedule::class);
    expect($schedule->events())->toHaveCount(3)
        ->and($schedule->dueEvents($this->app)->filter->filtersPass($this->app)->sole()->description)->toBe('allowed');
    Log::shouldHaveReceived('warning')->once();
    Log::shouldHaveReceived('error')->once();
});
