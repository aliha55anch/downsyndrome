<?php

namespace App\Jobs;

use App\Models\ConsultationRequestEmail;
use App\Services\GoogleAppsScriptMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendConsultationRequestEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;
    public array $backoff = [60, 300, 900];

    public function __construct(public int $outboxId) {}

    public function handle(GoogleAppsScriptMailer $mailer): void
    {
        $message = ConsultationRequestEmail::find($this->outboxId);
        if (! $message || in_array($message->status, ['accepted', 'sent'], true)) return;
        $message->increment('attempts');
        $mailer->sendConsultationRequestMessage($message->fresh());
    }

    public function failed(?\Throwable $exception): void
    {
        \Illuminate\Support\Facades\Log::error('Consultation request email delivery failed after retries.', [
            'outbox_id' => $this->outboxId,
            'exception' => $exception ? get_class($exception) : null,
            'error' => mb_substr($exception?->getMessage() ?? 'Email delivery failed.', 0, 500),
        ]);
        ConsultationRequestEmail::whereKey($this->outboxId)->whereNotIn('status', ['accepted', 'sent'])->update([
            'status' => 'failed',
            'last_error' => mb_substr($exception?->getMessage() ?? 'Email delivery failed.', 0, 2000),
            'updated_at' => now(),
        ]);
    }
}
