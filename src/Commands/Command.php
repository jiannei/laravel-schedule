<?php

/*
 * This file is part of the jiannei/laravel-schedule.
 *
 * (c) jiannei <longjian.huang@foxmail.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Schedule\Laravel\Commands;

use Illuminate\Console\Command as IlluminateCommand;
use Illuminate\Foundation\Bus\PendingDispatch;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Process\Process;

abstract class Command extends IlluminateCommand
{
    public function __construct()
    {
        parent::__construct();

        $this->defineGlobalOptions();
    }

    protected function defineGlobalOptions(): void
    {
        foreach ($this->getGlobalOptions() as $options) {
            $this->addOption(...array_values($options));
        }
    }

    protected function getGlobalOptions(): array
    {
        // array($name, $shortcut, $mode, $description, $defaultValue)
        return [
            ['queue', '-Q', InputOption::VALUE_OPTIONAL, 'Set the desired queue for the job', null],
            ['connection', '-C', InputOption::VALUE_OPTIONAL, 'Set the desired connection for the job.', null],
        ];
    }

    /**
     * 调度 Job.
     *
     * @param  mixed  $job
     * @return PendingDispatch
     */
    protected function dispatch($job)
    {
        $pendingDispatch = dispatch($job);

        if ($queue = $this->option('queue')) {
            $pendingDispatch->onQueue($queue);
        }

        if ($connection = $this->option('connection')) {
            $pendingDispatch->onConnection($connection);
        }

        return $pendingDispatch;
    }

    /**
     * @param  non-empty-list<string>  $command  Executable followed by its arguments.
     */
    protected function exec(array $command): ?int
    {
        return (new Process($command))
            ->setTty($this->isTtySupported())
            ->setWorkingDirectory(base_path())
            ->setTimeout(null)
            ->setIdleTimeout(null)
            ->mustRun(function ($type, $buffer) {
                $this->output->write($buffer);
            })
            ->getExitCode();
    }

    protected function isTtySupported(): bool
    {
        return config('app.env') !== 'testing' && Process::isTtySupported();
    }
}
