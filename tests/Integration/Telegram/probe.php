<?php

declare(strict_types=1);

use App\Actions\Telegram\FinishManagerDeliveryAction;
use App\Actions\Telegram\SaveTelegramIntegrationAction;
use App\DTOs\ManagerSendResult;
use App\Jobs\DeliverManagerAlertJob;
use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\KnowledgeItem;
use App\Models\Lead;
use App\Models\ManagerDelivery;
use App\Models\ManagerDeliveryAttempt;
use App\Models\Message;
use App\Models\Subscription;
use App\Models\TelegramIntegration;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

function enqueue(string $spec): string
{
    [$slug, $chat, $id] = explode(':', $spec);
    $workspace = Workspace::firstOrCreate(['slug' => $slug], ['name' => $slug]);
    if ($workspace->wasRecentlyCreated) {
        Subscription::create([
            'workspace_id' => $workspace->id, 'plan' => 'free', 'status' => 'active',
            'starts_at' => now()->subMinute(), 'leads_limit' => 2, 'leads_used' => $slug === 'C' ? 1 : 0,
        ]);
        TelegramIntegration::create([
            'workspace_id' => $workspace->id, 'bot_token' => '123:probe-'.$slug,
            'webhook_secret' => bin2hex(random_bytes(24)), 'manager_chat_id' => '900',
        ]);
        KnowledgeItem::create([
            'workspace_id' => $workspace->id, 'category' => 'faq', 'title' => 'probe', 'content' => 'kb-'.$slug,
        ]);
    }

    $job = new ProcessTelegramUpdateJob($workspace->telegramIntegrations()->sole()->id, [
        'message' => [
            'text' => $spec, 'chat' => ['id' => (int) $chat], 'message_id' => (int) $id,
            'from' => ['id' => (int) $chat, 'first_name' => $slug, 'is_bot' => false],
        ],
    ]);

    return Queue::connection($job->connection)->push($job);
}

function rotate(string $slug): int
{
    $workspace = Workspace::whereSlug($slug)->sole();
    $owner = User::create([
        'name' => 'Probe', 'email' => $slug.'@example.test', 'password' => bin2hex(random_bytes(16)),
        'role' => 'owner', 'workspace_id' => $workspace->id,
    ]);
    $old = '123:probe-'.$slug;
    $new = $old.'-new';
    $bot = ['is_bot' => true, 'first_name' => 'Probe'];
    Http::fake([
        'https://api.telegram.org/bot'.$old.'/getMe' => Http::response(['ok' => true, 'result' => [...$bot, 'id' => 123]]),
        'https://api.telegram.org/bot'.$new.'/getMe' => Http::response(['ok' => true, 'result' => [...$bot, 'id' => $slug === 'RD' ? 456 : 123]]),
    ]);
    try {
        app(SaveTelegramIntegrationAction::class)->execute($owner, [
            'bot_token' => $new, 'manager_chat_id' => $slug === 'RB' ? '900' : '901', 'is_active' => true,
        ]);
    } catch (Illuminate\Validation\ValidationException $exception) {
        guardStand($slug === 'RD' && isset($exception->errors()['bot_token']), 'unexpected rejection');
    }
    $current = $workspace->telegramIntegrations()->sole();
    guardStand(count(Http::recorded()) === 2 && $current->bot_token === ($slug === 'RD' ? $old : $new), 'rotation');

    return $current->config_version;
}

function snapshot(string $slug): array
{
    $workspace = Workspace::whereSlug($slug)->sole();
    $queue = Queue::connection('redis');
    $name = $queue->getQueue(null);
    $state = [
        'ready' => array_map(static fn (string $raw): string => json_decode($raw, true, flags: JSON_THROW_ON_ERROR)['id'],
            Redis::connection()->client()->lRange($name, 0, -1)),
        'deliveries' => ManagerDelivery::whereWorkspaceId($workspace->id)
            ->get(['id', 'status', 'current_attempt_id', 'error_code', 'available_at', 'lease_expires_at'])
            ->setVisible(['id', 'status', 'current_attempt_id', 'error_code', 'available_at', 'lease_expires_at']),
        'attempts' => ManagerDeliveryAttempt::whereWorkspaceId($workspace->id)->orderBy('id')
            ->get()->setVisible(['id', 'number', 'status', 'telegram_chat_id', 'telegram_message_id', 'error_code']),
        'used' => $workspace->activeSubscription->leads_used,
        'leads' => Lead::whereWorkspaceId($workspace->id)
            ->get(['id', 'external_chat_id', 'status', 'score', 'phone', 'temperature', 'ai_summary']),
        'messages' => Message::whereWorkspaceId($workspace->id)->orderBy('id')
            ->get(['id', 'lead_id', 'direction', 'content', 'telegram_message_id', 'ai_metadata'])
            ->makeVisible('ai_metadata'),
        'queue' => $queue->size(), 'failed' => DB::table('failed_jobs')->count(),
    ];
    foreach (['reserved', 'delayed'] as $set) {
        $state[$set] = [];
        foreach (Redis::connection()->client()->zRange($name.':'.$set, 0, -1, true) as $raw => $due) {
            $state[$set][json_decode($raw, true, flags: JSON_THROW_ON_ERROR)['id']] = (int) $due;
        }
    }

    return $state;
}

function managerProbe(string $command, string $slug): mixed
{
    $workspace = Workspace::whereSlug($slug)->sole();
    $delivery = ManagerDelivery::whereWorkspaceId($workspace->id)->sole();

    return match ($command) {
        'duplicate' => Queue::connection('redis')->push(new DeliverManagerAlertJob($workspace->id, $delivery->id)),
        'change' => $workspace->telegramIntegrations()->sole()->update(['manager_chat_id' => '901'])
            && $workspace->leads()->sole()->update(['ai_summary' => 'changed', 'score' => 8, 'phone' => null]),
        'late' => app(FinishManagerDeliveryAction::class)->execute(
            $workspace->id, $delivery->id, ManagerDeliveryAttempt::whereWorkspaceId($workspace->id)->oldest('id')->firstOrFail()->id,
            ManagerSendResult::accepted('900', 9999),
        ),
    };
}

function observeWait(): ?object
{
    $deadline = hrtime(true) + 10_000_000_000;
    do {
        $wait = DB::selectOne(<<<'SQL'
            SELECT l.OBJECT_NAME AS tbl, l.INDEX_NAME AS idx, l.LOCK_TYPE AS kind,
                   l.LOCK_MODE AS mode, l.LOCK_DATA AS record_key
            FROM performance_schema.data_lock_waits w
            JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID
            WHERE l.OBJECT_SCHEMA = DATABASE() AND l.LOCK_STATUS = 'WAITING'
            LIMIT 1
            SQL);
        if ($wait !== null) {
            return $wait;
        }
        usleep(25_000);
    } while (hrtime(true) < $deadline);

    return null;
}

try {
    require __DIR__.'/bootstrap.php';
    require __DIR__.'/WorkerProbe.php';
    $result = match ($argv[1]) {
        'migrate' => Artisan::call('migrate', ['--no-interaction' => true]),
        'push' => array_map('enqueue', array_slice($argv, 2)),
        'rotate' => rotate($argv[2]),
        'state' => snapshot($argv[2]),
        'recover' => Artisan::call('telegram:recover-deliveries'),
        'duplicate', 'late', 'change' => managerProbe($argv[1], $argv[2]),
        'wait' => observeWait(),
        'worker' => (function (string $file, string $mode): int {
            guardStand((bool) preg_match('/^worker[0-9]+$/D', $file), 'trace path');
            (new WorkerProbe($file, $mode))->install();

            return Artisan::call('queue:work', ['connection' => 'redis', '--once' => true, '--sleep' => 0]);
        })($argv[2], $argv[3]),
    };
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    // Never print connection parameters or a stack with credentials.
    fwrite(STDERR, get_class($e).' '.$e->getCode().' '.basename($e->getFile()).':'.$e->getLine()."\n");
    exit(1);
}
