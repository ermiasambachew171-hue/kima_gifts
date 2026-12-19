<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // RefreshDatabase must execute migrate:fresh immediately on every SAPI.
    public $mockConsoleOutput = false;
}
