<?php

declare(strict_types=1);

use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

test('test setup rejects unsafe configuration before refreshing the database', function (array $overrides, string $reason): void {
    $probe = new class('probe') extends TestCase
    {
        use RefreshDatabase;

        protected array $connectionsToTransact = ['secondary'];

        private array $overrides;

        public function probe(array $overrides): void
        {
            $this->overrides = $overrides;
            try {
                parent::setUp();
            } finally {
                parent::tearDown();
            }
        }

        public function createApplication(): Application
        {
            $app = parent::createApplication();
            // Even a broken guard cannot open a PDO connection in this probe.
            $app->instance('db', Mockery::mock(DatabaseManager::class));
            $config = $app['config'];
            $config->set('database.connections.secondary', $config->get('database.connections.sqlite'));
            $config->set($this->overrides);

            return $app;
        }

        protected function beforeRefreshingDatabase(): void
        {
            throw new LogicException('RefreshDatabase was reached.');
        }
    };

    expect(fn () => $probe->probe($overrides))->toThrow(RuntimeException::class, $reason);
})->with([
    'application environment' => [['app.env' => 'local'], 'Unsafe test environment'],
    'migration driver outside transaction list' => [['database.connections.sqlite.driver' => 'mysql'], 'must use SQLite :memory:'],
    'file-backed migration database' => [['database.connections.sqlite.database' => 'fixture.sqlite'], 'must use SQLite :memory:'],
    'additional transaction database' => [['database.connections.secondary.database' => 'fixture.sqlite'], 'must use SQLite :memory:'],
    'URL on additional connection' => [['database.connections.secondary.url' => 'sqlite:///fixture.sqlite'], 'clear the connection URL'],
    'split database target' => [['database.connections.sqlite.read' => ['database' => 'fixture.sqlite']], 'read/write overrides'],
]);
