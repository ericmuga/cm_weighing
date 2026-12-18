<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication {
        createApplication as bootApplication;
    }

    /**
     * Checked here, before any test trait opens a connection: tests write to
     * the database, so they must never run on the real one, and must never
     * reach Business Central.
     */
    public function createApplication()
    {
        $app = $this->bootApplication();

        $database = $app['config']->get('database.connections.sqlsrv.database');
        if (substr((string) $database, -5) !== '-test') {
            throw new \RuntimeException("Tests must use a database ending in '-test', not '{$database}'.");
        }

        foreach (['bc240', 'main'] as $external) {
            $app['config']->set("database.connections.{$external}.host", 'blocked-in-tests.invalid');
        }

        return $app;
    }
}
