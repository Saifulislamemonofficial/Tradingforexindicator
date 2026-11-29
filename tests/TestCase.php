<?php

namespace Tests;

use App\Models\Plan;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Plans are cached per process; tests roll back the database, so start clean.
        Plan::flushCache();
    }
}
