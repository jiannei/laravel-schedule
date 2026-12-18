<?php

/*
 * This file is part of the jiannei/laravel-schedule.
 *
 * (c) jiannei <longjian.huang@foxmail.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Schedule\Laravel;

use Illuminate\Console\Application;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ProcessUtils;
use InvalidArgumentException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Input\ArgvInput;
use Throwable;

final class ScheduleRegistrar
{
    /** @param array<string, Command> $commands */
    public function __construct(private readonly array $commands)
    {
    }

    public function register(Schedule $schedule, Model $task): void
    {
        try {
            $command = $this->validate($task);

            // Laravel's parameter compiler leaves some option tokens unquoted.
            $arguments = array_map(ProcessUtils::escapeArgument(...), $task->parameters ?? []);
            $line = implode(' ', [$task->command, ...$arguments]);
            $event = $schedule->exec(Application::formatCommandString($line));
            $event->cron($task->expression)->name($task->description)->timezone($task->timezone);
            $this->configure($event, $task);

            foreach (['skip', 'when', 'before', 'after', 'onSuccess', 'onFailure'] as $hook) {
                if (method_exists($command, $hook)) {
                    $event->$hook($command->$hook($event, $task));
                }
            }
        } catch (Throwable $exception) {
            if (! isset($event) && $exception instanceof InvalidArgumentException) {
                Log::warning('Skipping invalid scheduled task.', [
                    'schedule_id' => $task->getKey(),
                    'reason' => $exception->getMessage(),
                ]);

                return;
            }

            // Schedule::exec() appends the event before custom hooks are applied.
            if (isset($event)) {
                $event->when(false);
            }
            Log::error('Failed to register scheduled task.', [
                'schedule_id' => $task->getKey(),
                'exception' => $exception,
            ]);
        }
    }

    private function validate(Model $task): Command
    {
        $name = $task->command;
        if (! isset($this->commands[$name]) || ! preg_match('/\A[a-zA-Z0-9_][a-zA-Z0-9:_.-]*\z/', $name)) {
            throw new InvalidArgumentException('Unknown or invalid Artisan command.');
        }

        $rules = [
            'expression' => ['required', 'string', 'cron_expression'],
            'timezone' => ['required', 'timezone'],
            'without_overlapping' => ['integer', 'min:0'],
            'output_email' => ['nullable', 'email'],
        ];
        $validator = Validator::make($task->only(array_keys($rules)), $rules);
        if ($validator->fails()) {
            throw new InvalidArgumentException('Invalid fields: '.implode(', ', $validator->errors()->keys()));
        }

        foreach (['parameters', 'environments'] as $field) {
            $raw = $task->getRawOriginal($field);
            if ($raw === null) {
                continue;
            }

            // A malformed JSON value can silently turn into null through Eloquent's array cast.
            $values = $task->$field;
            if (! str_starts_with(ltrim($raw), '[') || ! is_array($values) || ! array_is_list($values)
                || ! array_all($values, fn ($value) => is_string($value) && ! str_contains($value, "\0"))) {
                throw new InvalidArgumentException("Invalid string list in {$field}.");
            }
        }

        if ($task->output_file_path !== null) {
            if (! preg_match('/\A[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\.log\z/', $task->output_file_path)
                || is_link($this->outputPath($task))) {
                throw new InvalidArgumentException('Invalid log filename or symbolic link.');
            }
        }

        $command = $this->commands[$name];
        try {
            new ArgvInput([$name, ...($task->parameters ?? [])], $command->getNativeDefinition());
        } catch (ExceptionInterface) {
            throw new InvalidArgumentException('Parameters do not match the command signature.');
        }

        return $command;
    }

    private function outputPath(Model $task): string
    {
        return rtrim(config('schedule.output.path'), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$task->output_file_path;
    }

    private function configure(Event $event, Model $task): void
    {
        if ($task->environments) {
            $event->environments($task->environments);
        }

        if ($task->without_overlapping) {
            $event->withoutOverlapping($task->without_overlapping);
        }

        if ($task->on_one_server) {
            $event->onOneServer();
        }

        if ($task->in_background) {
            $event->runInBackground();
        }

        if ($task->in_maintenance_mode) {
            $event->evenInMaintenanceMode();
        }

        if ($task->output_file_path) {
            $event->sendOutputTo($this->outputPath($task), $task->output_append);
        }

        if ($task->output_email) {
            if ($task->output_email_on_failure) {
                $event->emailOutputOnFailure($task->output_email);
            } else {
                $event->emailOutputTo($task->output_email);
            }
        }
    }
}
