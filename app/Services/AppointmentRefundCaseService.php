<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentRefundCase;
use App\Models\PaymentRefund;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AppointmentRefundCaseService
{
    public function __construct(
        private readonly SafepayPaymentGateway $gateway,
        private readonly AppointmentLifecycleNotifier $notifier,
        private readonly AppointmentEmailDispatcher $emails,
    ) {}

    /**
     * Opens one refund case for a cancelled appointment whose payment was captured.
     * Free and unpaid appointments, and payments that are already fully refunded, get no case.
     */
    public function requestRemainingAmount(Appointment $appointment, ?User $actor, string $reason): ?AppointmentRefundCase
    {
        $payment = $appointment->payments()->whereIn('status', [PaymentTransaction::PAID, 'partially_refunded'])->whereNotNull('paid_at')->first();
        if (! $payment) return null;
        $refunded = $this->verifiedRefundedMinor($payment);
        $remaining = max(0, $payment->amount_minor - $refunded);
        if ($remaining === 0) return null;

        $case = AppointmentRefundCase::firstOrCreate(['idempotency_key' => 'appointment-'.$appointment->id.'-refund'], [
            'appointment_id' => $appointment->id,
            'payment_transaction_id' => $payment->id,
            'requested_by' => $actor?->id,
            'reason' => mb_substr($reason, 0, 500),
            'amount_minor' => $remaining,
            'amount_previously_refunded_minor' => $refunded,
            'currency' => $payment->currency,
            'status' => AppointmentRefundCase::PENDING_REVIEW,
            'requested_at' => now(),
        ]);
        if ($case->wasRecentlyCreated) {
            $appointment->events()->create([
                'actor_user_id' => $actor?->id, 'event_type' => 'refund_case_opened',
                'details' => ['refund_case_id' => $case->id, 'amount_minor' => $case->amount_minor], 'created_at' => now(),
            ]);
        }

        return $case;
    }

    /**
     * Admin approval: reserves the refundable amount, sends the refund to Safepay and records the answer.
     * Success is recorded only when Safepay's signed payment.refunded webhook arrives.
     */
    public function approve(AppointmentRefundCase $refundCase, User $admin, ?string $note = null): AppointmentRefundCase
    {
        $prepared = DB::transaction(function () use ($refundCase, $admin, $note): ?array {
            $case = AppointmentRefundCase::whereKey($refundCase->id)->lockForUpdate()->firstOrFail();
            if (! in_array($case->status, AppointmentRefundCase::ACTIONABLE, true)) {
                throw ValidationException::withMessages(['refund' => 'This refund is already '.str_replace('_', ' ', $case->status).'. It cannot be sent again.']);
            }
            $payment = PaymentTransaction::whereKey($case->payment_transaction_id)->lockForUpdate()->firstOrFail();
            if ($payment->provider !== 'safepay' || $payment->paid_at === null || ! filled($payment->provider_reference)
                || ! in_array($payment->status, [PaymentTransaction::PAID, 'partially_refunded', 'refunded'], true)) {
                throw ValidationException::withMessages(['refund' => 'Only a verified, captured Safepay payment can be refunded.']);
            }

            $refunded = $this->verifiedRefundedMinor($payment);
            // Money already promised to other refunds that Safepay has not confirmed yet.
            $inFlight = (int) AppointmentRefundCase::where('payment_transaction_id', $payment->id)->whereKeyNot($case->id)
                ->where('status', AppointmentRefundCase::PROCESSING)->sum('amount_minor');
            $remaining = $payment->amount_minor - $refunded - $inFlight;
            if ($remaining < 1) {
                if ($refunded >= $payment->amount_minor) {
                    $case->update(['status' => AppointmentRefundCase::SUCCEEDED, 'completed_at' => now(), 'approved_by' => $admin->id, 'approved_at' => now(), 'admin_note' => $note]);
                    $case->appointment->events()->create(['actor_user_id' => $admin->id, 'event_type' => 'refund_case_already_settled', 'details' => ['refund_case_id' => $case->id], 'created_at' => now()]);
                    return null;
                }
                throw ValidationException::withMessages(['refund' => 'Nothing is left to refund on this payment while another refund is still processing.']);
            }

            $amount = min($case->amount_minor, $remaining);
            $case->update([
                'status' => AppointmentRefundCase::PROCESSING, 'approved_by' => $admin->id, 'approved_at' => now(), 'admin_note' => $note,
                'amount_minor' => $amount, 'amount_previously_refunded_minor' => $refunded,
                'attempt_count' => $case->attempt_count + 1, 'last_attempt_at' => now(),
                'provider_reference' => $payment->provider_reference, 'provider_state' => null, 'failure_reason' => null,
            ]);
            $case->appointment->events()->create([
                'actor_user_id' => $admin->id, 'event_type' => 'refund_approved_sent_to_safepay',
                'details' => ['refund_case_id' => $case->id, 'amount_minor' => $amount, 'attempt' => $case->attempt_count], 'created_at' => now(),
            ]);

            return ['tracker' => $payment->provider_reference, 'amount' => $amount, 'currency' => $payment->currency];
        }, attempts: 3);

        if ($prepared === null) return $refundCase->fresh();

        try {
            $answer = $this->gateway->refund($prepared['tracker'], $prepared['amount'], $prepared['currency']);
        } catch (RuntimeException $exception) {
            // Configuration problems are found before any request leaves the server.
            $answer = ['outcome' => 'rejected', 'state' => null, 'error_codes' => [$exception->getMessage()], 'http_status' => null];
        }

        $case = DB::transaction(function () use ($refundCase, $admin, $answer): AppointmentRefundCase {
            $case = AppointmentRefundCase::whereKey($refundCase->id)->lockForUpdate()->firstOrFail();
            // The signed webhook may already have settled the case while the API call was running.
            if ($case->status !== AppointmentRefundCase::PROCESSING) return $case;
            $reason = $answer['error_codes'] ? 'Safepay: '.implode(', ', $answer['error_codes']) : null;
            $changes = match ($answer['outcome']) {
                'accepted' => ['provider_state' => $answer['state'], 'failure_reason' => null],
                'rejected' => ['status' => AppointmentRefundCase::FAILED, 'provider_state' => $answer['state'],
                    'failure_reason' => mb_substr($reason ?? 'Safepay refused the refund request (HTTP '.($answer['http_status'] ?? 'n/a').').', 0, 255)],
                default => ['provider_state' => $answer['state'],
                    'failure_reason' => 'Safepay did not confirm the result. Wait for the Safepay webhook, or check the payment in Safepay before marking it failed.'],
            };
            $case->update($changes);
            $case->appointment->events()->create([
                'actor_user_id' => $admin->id, 'event_type' => 'refund_safepay_'.$answer['outcome'],
                'details' => ['refund_case_id' => $case->id, 'provider_state' => $answer['state'], 'http_status' => $answer['http_status']], 'created_at' => now(),
            ]);

            return $case;
        });

        $appointment = $case->appointment()->first();
        $amountText = $case->currency.' '.number_format($case->amount_minor / 100, 2);
        if ($case->status === AppointmentRefundCase::FAILED) {
            $this->notifier->notify($appointment, 'refund_failed', 'Refund delayed', 'Safepay could not process your '.$amountText.' refund yet. Our team will retry it.', true);
            $this->emails->dispatch($appointment, 'refund_failed', [$appointment->patient]);
        } elseif ($case->status === AppointmentRefundCase::PROCESSING) {
            $this->notifier->notify($appointment, 'refund_processing', 'Refund sent to Safepay', 'A refund of '.$amountText.' was sent to Safepay. You will be notified when Safepay confirms it.', true);
            $this->emails->dispatch($appointment, 'refund_processing', [$appointment->patient]);
        }

        return $case;
    }

    public function reject(AppointmentRefundCase $refundCase, User $admin, string $note): AppointmentRefundCase
    {
        $case = DB::transaction(function () use ($refundCase, $admin, $note): AppointmentRefundCase {
            $case = AppointmentRefundCase::whereKey($refundCase->id)->lockForUpdate()->firstOrFail();
            if (! in_array($case->status, AppointmentRefundCase::ACTIONABLE, true)) {
                throw ValidationException::withMessages(['refund' => 'Only a refund waiting for review or one that failed can be rejected.']);
            }
            $case->update(['status' => AppointmentRefundCase::REJECTED, 'approved_by' => $admin->id, 'admin_note' => $note, 'completed_at' => now()]);
            $case->appointment->events()->create(['actor_user_id' => $admin->id, 'event_type' => 'refund_rejected', 'details' => ['refund_case_id' => $case->id], 'created_at' => now()]);
            return $case;
        });
        $appointment = $case->appointment()->first();
        $this->notifier->notify($appointment, 'refund_rejected', 'Refund not approved', 'The refund for appointment LS-APT-'.$appointment->id.' was not approved. '.$note, true);
        $this->emails->dispatch($appointment, 'refund_rejected', [$appointment->patient]);

        return $case;
    }

    /** For a request whose outcome Safepay never confirmed: the admin checked Safepay and saw no refund. */
    public function markFailed(AppointmentRefundCase $refundCase, User $admin, string $note): AppointmentRefundCase
    {
        return DB::transaction(function () use ($refundCase, $admin, $note): AppointmentRefundCase {
            $case = AppointmentRefundCase::whereKey($refundCase->id)->lockForUpdate()->firstOrFail();
            if ($case->status !== AppointmentRefundCase::PROCESSING) {
                throw ValidationException::withMessages(['refund' => 'Only a processing refund can be marked failed.']);
            }
            $case->update(['status' => AppointmentRefundCase::FAILED, 'admin_note' => $note, 'failure_reason' => 'Marked failed by an administrator after checking Safepay.']);
            $case->appointment->events()->create(['actor_user_id' => $admin->id, 'event_type' => 'refund_marked_failed', 'details' => ['refund_case_id' => $case->id], 'created_at' => now()]);
            return $case;
        });
    }

    public function verifiedRefundedMinor(PaymentTransaction $payment): int
    {
        return (int) PaymentRefund::where('payment_transaction_id', $payment->id)->where('status', 'succeeded')->sum('amount_minor');
    }
}
