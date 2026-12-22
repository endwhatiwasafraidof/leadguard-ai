<?php

declare(strict_types=1);

use App\Contracts\LeadAnalyzerInterface;
use App\DTOs\LeadAnalysisResult;
use App\Jobs\DeliverManagerAlertJob;
use App\Models\Lead;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

final readonly class WorkerProbe implements LeadAnalyzerInterface
{
    public function __construct(private string $file, private string $mode) {}

    public function install(): void
    {
        app()->instance(LeadAnalyzerInterface::class, $this);
        Event::listen(JobQueueing::class, function (JobQueueing $event): void {
            if ($event->job instanceof DeliverManagerAlertJob) {
                $this->barrier('dispatch');
            }
        });
        Event::listen(TransactionCommitted::class, function (): void {
            $this->barrier('claim');
        });
        DB::connection()->beforeExecuting(function (string $sql): void {
            if (str_contains($sql, 'from `workspaces`') && str_contains($sql, 'for update')) {
                $this->barrier('lock');
            }
        });
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->record(['start', $event->job->getJobId(), $event->job->attempts()]);
        });
        Event::listen(JobProcessed::class, function (JobProcessed $event): void {
            $this->record(['done', $event->job->getJobId()]);
        });
        Event::listen(JobReleasedAfterException::class, function (JobReleasedAfterException $event): void {
            $reason = $event->exception->getMessage();
            $expected = ['Injected analysis failure', 'Telegram delivery failed; retry the saved response.'];
            $this->record(['release', $event->job->getJobId(), $event->backoff,
                in_array($reason, $expected, true) ? $reason : $event->exception::class]);
        });

        Http::fake(['https://api.telegram.org/bot123:probe-*/sendMessage' => function (Request $request): PromiseInterface {
            $chat = (string) $request['chat_id'];
            $target = $chat === '900' ? 'manager' : 'client';
            $ok = $this->mode !== 'fail-'.$target;
            // Verify the exact endpoint without recording a bot token in the trace.
            $this->record([$target, $request->method(), hash('sha256', $request->url()), $chat, $request['text'], $ok]);
            if ($target === 'client') {
                $this->barrier('http');
            } else {
                if (DB::transactionLevel() !== 0) {
                    throw new RuntimeException('Manager HTTP inside transaction');
                }
                $this->barrier('accepted');
                if (! $ok) {
                    return Http::response(['ok' => false, 'error_code' => 429], 429);
                }
            }

            return Http::response(['ok' => $ok, 'result' => [
                'chat' => ['id' => (int) $chat], 'message_id' => 501,
            ]], $ok ? 200 : 503);
        }]);
    }

    public function analyze(Lead $lead, string $incomingMessage, Collection $knowledgeItems, Collection $conversationHistory): LeadAnalysisResult
    {
        $knowledge = $knowledgeItems->sole()->content;
        $this->record(['analyze', $knowledge, $incomingMessage, $conversationHistory->pluck('content')->all()]);
        $this->barrier('analysis');
        if ($this->mode === 'fail-analysis') {
            throw new RuntimeException('Injected analysis failure');
        }

        // Make a mixed alert observable: only the first analysis in B qualifies.
        $hot = $incomingMessage !== 'B:7:1';

        return new LeadAnalysisResult($hot ? 91 : 9, $hot ? 'hot' : 'cold', $hot ? 'qualified' : 'qualifying',
            null, '+12025550123', null, $incomingMessage, [], $knowledge.'|'.$incomingMessage, $hot);
    }

    private function record(array $event): void
    {
        file_put_contents($this->file, json_encode($event, JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
    }

    private function barrier(string $phase): void
    {
        if ($this->mode !== 'pause-'.$phase) {
            return;
        }

        touch($this->file.'.paused');
        $deadline = hrtime(true) + 45_000_000_000;
        while (! is_file($this->file.'.resume')) {
            if (hrtime(true) > $deadline) {
                throw new RuntimeException('Barrier timed out');
            }
            usleep(20_000);
        }
    }
}
