<?php

use Jiannei\Schedule\Laravel\Tests\TestCase;

pest()->extend(TestCase::class)->in(__DIR__);

// The Artisan subprocess launched by schedule:run needs the package autoloader.
$_ENV['TESTBENCH_WORKING_PATH'] = dirname(__DIR__);
