<?php

declare(strict_types=1);

namespace Sve1lov\Stock\Tests;

use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase;
use Sve1lov\Stock\StockServiceProvider;
use Symfony\Component\Process\Process;

abstract class DatabaseTestCase extends TestCase
{
    private string $schema;

    protected function getPackageProviders($app): array
    {
        return [StockServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->schema = 'test_'.bin2hex(random_bytes(8));
        $app['config']->set('database.default', 'pgsql');
        $app['config']->set('database.connections.pgsql', [
            'driver' => 'pgsql',
            'host' => getenv('PGHOST') ?: '127.0.0.1',
            'port' => getenv('PGPORT') ?: 5432,
            'database' => getenv('PGDATABASE') ?: 'postgres',
            'username' => getenv('PGUSER') ?: 'postgres',
            'password' => getenv('PGPASSWORD') ?: '',
            'search_path' => $this->schema,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE SCHEMA '.$this->schema);
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        try {
            DB::statement('DROP SCHEMA IF EXISTS '.$this->schema.' CASCADE');
        } finally {
            parent::tearDown();
        }
    }

    protected function startWorker(string ...$args): Process
    {
        $process = new Process([PHP_BINARY, __DIR__.'/worker.php', ...$args], env: ['TEST_SCHEMA' => $this->schema]);
        $process->start();
        return $process;
    }

    protected function waitForBlockedWorkers(Process ...$workers): void
    {
        $deadline = microtime(true) + 15;
        do {
            DB::statement('SELECT pg_stat_clear_snapshot()');
            $count = DB::scalar("SELECT count(*) FROM pg_stat_activity WHERE application_name = ? AND wait_event_type = 'Lock'", [$this->schema]);
            if ((int) $count === count($workers)) {
                return;
            }
            foreach ($workers as $worker) {
                self::assertTrue($worker->isRunning(), $worker->getErrorOutput());
            }
            usleep(10000);
        } while (microtime(true) < $deadline);

        self::fail('Workers did not reach the database lock.');
    }
}
