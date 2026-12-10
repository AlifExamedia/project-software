<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Process;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // This app drives macOS (open, osascript, herd). No test may run a real
        // command: each one must be faked by the test, or it throws.
        Process::fake([]);
        Process::preventStrayProcesses();
    }
}
