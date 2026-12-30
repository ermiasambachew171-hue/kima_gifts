<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Concerns\BuildsOccasionFixtures;

abstract class TestCase extends BaseTestCase
{
    use BuildsOccasionFixtures;

    // RefreshDatabase must execute migrate:fresh immediately on every SAPI.
    public $mockConsoleOutput = false;
}
