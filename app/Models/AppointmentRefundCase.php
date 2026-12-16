<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppointmentRefundCase extends Model
{
    public const PENDING_REVIEW = 'pending_review';
    public const PROCESSING = 'processing';
    public const SUCCEEDED = 'succeeded';
    public const FAILED = 'failed';
    public const REJECTED = 'rejected';

    /** Statuses an admin can approve (send to Safepay) or reject. */
    public const ACTIONABLE = [self::PENDING_REVIEW, self::FAILED];

    protected $fillable = ['appointment_id', 'payment_transaction_id', 'requested_by', 'approved_by', 'approved_at', 'idempotency_key', 'reason', 'amount_minor', 'amount_previously_refunded_minor', 'deduction_minor', 'currency', 'status', 'attempt_count', 'last_attempt_at', 'provider_reference', 'provider_state', 'failure_reason', 'admin_note', 'requested_at', 'completed_at'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'amount_previously_refunded_minor' => 'integer', 'deduction_minor' => 'integer', 'attempt_count' => 'integer', 'requested_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'last_attempt_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }

    public function appointment(): BelongsTo { return $this->belongsTo(Appointment::class); }
    public function payment(): BelongsTo { return $this->belongsTo(PaymentTransaction::class, 'payment_transaction_id'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function verifiedRefunds(): HasMany { return $this->hasMany(PaymentRefund::class, 'appointment_refund_case_id'); }
}
