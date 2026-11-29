<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Safety net: the tests wipe their database on every run (RefreshDatabase). Refuse to start if they
     * are pointed at anything that is not clearly a TEST database, so the real data can never be erased.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $default = (string) $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$default}.database");

        if ($default !== 'sqlite' && ! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "Refusing to run the tests on database \"{$database}\". The tests erase their database, so its name must end in _test (for example it_ticketing_test). Check phpunit.xml."
            );
        }

        return $app;
    }
}
