<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

function guardStand(bool $condition, string $reason): void
{
    if (! $condition) {
        fwrite(STDERR, "Stand rejected: $reason\n");
        exit(78);
    }
}

$root = (string) getenv('LG_ROOT');
$run = (string) getenv('LG_RUN');
guardStand(PHP_SAPI === 'cli' && preg_match('/^lg[a-f0-9]{20}$/D', $run)
    && str_starts_with(basename($root), 'lg-telegram-') && is_dir($root)
    && realpath($root) === getcwd() && getenv('APP_ENV') === 'testing', 'launcher');

$uuid = parse_ini_file($root.'/mysql/data/auto.cnf')['server-uuid'] ?? null;
guardStand(is_string($uuid) && $uuid !== '', 'fresh MySQL data directory');

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->useEnvironmentPath($root)->useStoragePath($root.'/storage');
guardStand(! $app->configurationIsCached() && ! is_file($root.'/.env')
    && ! is_file($root.'/.env.testing'), 'cached configuration or environment file');
$app->make(Kernel::class)->bootstrap();
Http::preventStrayRequests();

$db = config('database.connections.mysql');
$redis = config('database.redis.default');
$queue = config('queue.connections.redis');
guardStand($app->environment('testing') && config('database.default') === 'mysql'
    && $db['driver'] === 'mysql' && $db['host'] === '127.0.0.1' && $db['unix_socket'] === ''
    && $db['database'] === $run && $db['username'] === $run && strlen($db['password']) === 64
    && $db['url'] === null && ! isset($db['read']) && ! isset($db['write'])
    && $redis['host'] === '127.0.0.1' && $redis['url'] === null && strlen($redis['password']) === 64
    && (int) $redis['database'] === 9 && config('database.redis.options.prefix') === $run.':'
    && config('queue.default') === 'redis' && config('services.telegram.queue_connection') === 'redis'
    && $queue['connection'] === 'default' && $queue['queue'] === $run && $queue['driver'] === 'redis'
    && config('queue.failed.database') === 'mysql' && config('cache.default') === 'array', 'connection settings');

// Prove both live server identities in every process before migrations, push or pop.
$identity = DB::selectOne('SELECT @@server_uuid AS uuid, @@datadir AS folder, @@port AS port, DATABASE() AS db');
guardStand($identity->uuid === $uuid && $identity->db === $run && (int) $identity->port === (int) $db['port']
    && realpath($identity->folder) === realpath($root.'/mysql/data'), 'MySQL identity');

$server = Redis::connection()->client()->info('server');
guardStand((int) $server['process_id'] === (int) getenv('LG_REDIS_PID')
    && (int) $server['tcp_port'] === (int) $redis['port'], 'Redis identity');
