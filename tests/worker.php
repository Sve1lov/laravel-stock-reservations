<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager;
use Sve1lov\Stock\Reservations;

require __DIR__.'/../vendor/autoload.php';

$schema = getenv('TEST_SCHEMA');
if (! is_string($schema) || ! preg_match('/^test_[0-9a-f]{16}$/D', $schema)) {
    exit(2);
}

$db = new Manager();
$db->addConnection([
    'driver' => 'pgsql',
    'host' => getenv('PGHOST') ?: '127.0.0.1',
    'port' => getenv('PGPORT') ?: 5432,
    'database' => getenv('PGDATABASE') ?: 'postgres',
    'username' => getenv('PGUSER') ?: 'postgres',
    'password' => getenv('PGPASSWORD') ?: '',
    'search_path' => $schema,
]);
$connection = $db->getConnection();
$connection->selectOne("SELECT set_config('application_name', ?, false)", [$schema]);

try {
    echo (new Reservations($connection))->reserve($argv[1], 'A-1', 1);
} catch (DomainException $e) {
    echo $e->getMessage();
}
