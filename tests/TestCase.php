<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        // Laravel runs the test-case callbacks and RefreshDatabase after this returns.
        $config = $this->app['config'];
        if (! $this->app->environment('testing') || $config->get('app.env') !== 'testing') {
            throw new RuntimeException('Unsafe test environment: Laravel must be running in testing.');
        }

        $default = $config->get('database.default');
        $connections = $config->get('database.connections');
        $transactions = method_exists($this, 'connectionsToTransact') ? $this->connectionsToTransact() : [];

        // Migrations use the default even when the transaction list specifies other connections.
        foreach ([$default, ...$transactions] as $name) {
            $name ??= $default;
            $connection = is_string($name) && ! str_contains($name, '::') ? ($connections[$name] ?? null) : null;

            if (($connection['driver'] ?? null) !== 'sqlite' || ($connection['database'] ?? null) !== ':memory:') {
                throw new RuntimeException('Unsafe test database: every migration and transaction connection must use SQLite :memory:.');
            }

            if (! in_array($connection['url'] ?? null, [null, ''], true) || isset($connection['read']) || isset($connection['write'])) {
                throw new RuntimeException('Unsafe test database: clear the connection URL and read/write overrides for in-memory tests.');
            }
        }

        Http::preventStrayRequests();
    }
}
