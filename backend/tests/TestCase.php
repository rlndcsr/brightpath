<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\MailIsolation;

abstract class TestCase extends BaseTestCase
{
    /**
     * Feature 003 (T008, N3): no test runs unless its effective mailer is the in-memory array transport.
     */
    protected function setUp(): void
    {
        MailIsolation::captureInheritedEnvironment();

        parent::setUp();

        MailIsolation::assertIsolated($this->app);
    }
}
