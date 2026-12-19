<?php

namespace App\Support;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sends outbox emails straight after the response, so they arrive even on hosts that do not run a
 * queue worker. The outbox row keeps the result: a failed row is retried by the scheduled command.
 * Set OUTBOX_DELIVERY=queue when a permanent queue worker handles the jobs instead.
 */
class OutboxDelivery
{
    /** @param ShouldQueue&object{outboxId: int} $job */
    public static function send(ShouldQueue $job): void
    {
        if (config('services.outbox.delivery') === 'queue') {
            dispatch($job)->afterCommit();

            return;
        }

        DB::afterCommit(function () use ($job): void {
            $deliver = static function () use ($job): void {
                try {
                    dispatch_sync($job);
                } catch (Throwable $exception) {
                    // The job already marked its outbox row as failed, so only the log entry is needed here.
                    report($exception);
                }
            };
            // Commands (the scheduler) have nobody waiting for a page, so they send immediately.
            app()->runningInConsole() && ! app()->runningUnitTests() ? $deliver() : app()->terminating($deliver);
        });
    }
}
