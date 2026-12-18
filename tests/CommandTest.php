<?php

/*
 * This file is part of the jiannei/laravel-schedule.
 *
 * (c) jiannei <longjian.huang@foxmail.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Illuminate\Contracts\Console\Kernel;
use Jiannei\Schedule\Laravel\Commands\Command;

it('uses the Artisan signature and description without an enum', function () {
    $command = new class extends Command
    {
        protected $signature = 'reports:send {recipient}';

        protected $description = 'Send reports';
    };

    expect($command->getName())->toBe('reports:send')
        ->and($command->getDescription())->toBe('Send reports')
        ->and($command->getDefinition()->hasArgument('recipient'))->toBeTrue()
        ->and($command->getDefinition()->hasOption('connection'))->toBeTrue()
        ->and($command->getDefinition()->hasOption('queue'))->toBeTrue();
});

it('passes process arguments literally without shell expansion', function () {
    $command = new class extends Command
    {
        protected $signature = 'reports:echo';

        public function handle(): int
        {
            return $this->exec([PHP_BINARY, '-r', 'echo $argv[1];', 'two words & $HOME']);
        }
    };

    $this->app->make(Kernel::class)->registerCommand($command);
    $this->artisan('reports:echo')->expectsOutput('two words & $HOME')->assertSuccessful();
});
