<?php

/*
 * This file is part of the jiannei/laravel-schedule.
 *
 * (c) jiannei <longjian.huang@foxmail.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Jiannei\Schedule\Laravel\Tests\TestCase;

pest()->extend(TestCase::class)->in(__DIR__);

// The Artisan subprocess launched by schedule:run needs the package autoloader.
$_ENV['TESTBENCH_WORKING_PATH'] = dirname(__DIR__);
