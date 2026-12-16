<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Appointment extends Model
{
    public const PENDING_PAYMENT = 'pending_payment';
    public const PENDING_CONFIRMATION = 'pending_confirmation';
    public const PENDING_CANCELLATION = 'pending_cancellation';
    public const CONFIRMED = 'confirmed';
    public const RESCHEDULED = 'rescheduled';
    public const CANCELLED = 'cancelled';
    public const COMPLETED = 'completed';
    public const NO_SHOW = 'no_show';
    public const EXPIRED = 'expired';

    public const BLOCKING_STATUSES = [self::PENDING_PAYMENT, self::PENDING_CONFIRMATION, self::PENDING_CANCELLATION, self::CONFIRMED, self::RESCHEDULED];
    public const STATUSES = [self::PENDING_PAYMENT, self::PENDING_CONFIRMATION, self::PENDING_CANCELLATION, self::CONFIRMED, self::RESCHEDULED, self::CANCELLED, self::COMPLETED, self::NO_SHOW, self::EXPIRED];

    protected $fillable = [
        'patient_user_id', 'doctor_profile_id', 'consultation_option_id', 'doctor_appointment_slot_id', 'consultation_type', 'duration_minutes',
        'starts_at', 'ends_at', 'timezone', 'meeting_link', 'check_in_code', 'amount_minor', 'currency', 'status', 'hold_expires_at',
        'slot_lock_key', 'idempotency_key', 'cancelled_by', 'cancellation_reason', 'reschedule_count',
        'reminder_24h_sent_at', 'reminder_1h_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => UtcDateTime::class, 'ends_at' => UtcDateTime::class,
            'hold_expires_at' => UtcDateTime::class, 'reminder_24h_sent_at' => UtcDateTime::class,
            'reminder_1h_sent_at' => UtcDateTime::class, 'amount_minor' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // A confirmed in-person booking always carries a unique code the doctor matches at the clinic.
        static::saving(function (self $appointment): void {
            if ($appointment->consultation_type === 'in_person'
                && blank($appointment->check_in_code)
                && in_array($appointment->status, [self::CONFIRMED, self::RESCHEDULED, self::PENDING_CANCELLATION], true)) {
                $appointment->check_in_code = self::newCheckInCode();
            }
        });
    }

    public static function newCheckInCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O/1/I so it is easy to read out loud
        do {
            $code = 'LS-'.collect(range(1, 6))->map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)])->implode('');
        } while (self::where('check_in_code', $code)->exists());

        return $code;
    }

    /** Where an in-person visit takes place: the address saved on the slot, else the doctor's clinic. */
    public function clinicAddress(): ?string
    {
        $profile = $this->doctorProfile;
        $fallback = collect([$profile?->workplace, $profile?->workplace_address, $profile?->city])->filter()->join(', ');

        return $this->doctorSlot?->clinic_location ?: ($fallback !== '' ? $fallback : null);
    }

    public function patient(): BelongsTo { return $this->belongsTo(User::class, 'patient_user_id'); }
    public function doctorProfile(): BelongsTo { return $this->belongsTo(DoctorProfile::class); }
    public function consultationOption(): BelongsTo { return $this->belongsTo(DoctorConsultationOption::class); }
    public function doctorSlot(): BelongsTo { return $this->belongsTo(DoctorAppointmentSlot::class, 'doctor_appointment_slot_id'); }
    public function events(): HasMany { return $this->hasMany(AppointmentEvent::class)->orderByDesc('created_at'); }
    public function payments(): MorphMany { return $this->morphMany(PaymentTransaction::class, 'payable')->latest(); }
    public function emailOutbox(): HasMany { return $this->hasMany(AppointmentEmail::class); }
    public function cancellationRequest(): HasOne { return $this->hasOne(AppointmentCancellationRequest::class); }
    public function prescription(): HasOne { return $this->hasOne(AppointmentPrescription::class); }
    public function refundCases(): HasMany { return $this->hasMany(AppointmentRefundCase::class); }

    public function localStartsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->getRawOriginal('starts_at'), 'UTC')->setTimezone($this->timezone);
    }

    public function startsAtUtc(): CarbonImmutable { return CarbonImmutable::parse($this->getRawOriginal('starts_at'), 'UTC'); }

    public function localEndsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->getRawOriginal('ends_at'), 'UTC')->setTimezone($this->timezone);
    }

    public function endsAtUtc(): CarbonImmutable { return CarbonImmutable::parse($this->getRawOriginal('ends_at'), 'UTC'); }

    public function holdExpiresAtUtc(): ?CarbonImmutable
    {
        $raw = $this->getRawOriginal('hold_expires_at');
        return $raw ? CarbonImmutable::parse($raw, 'UTC') : null;
    }

    /** Appointments that keep their time slot taken: firm bookings plus payments still inside their reservation window. */
    public function scopeHoldingSlot($query)
    {
        return $query->where(function ($q): void {
            $q->whereIn('status', [self::PENDING_CANCELLATION, self::CONFIRMED, self::RESCHEDULED])
                ->orWhere(fn ($review) => $review->where('status', self::PENDING_CONFIRMATION)->whereNotNull('slot_lock_key'))
                ->orWhere(fn ($pending) => $pending->where('status', self::PENDING_PAYMENT)->where('hold_expires_at', '>', now('UTC')));
        });
    }

    /** Bookings that own their slot for good (not waiting for payment). */
    public function scopeFirmlyBooked($query)
    {
        return $query->where(function ($q): void {
            $q->whereIn('status', [self::PENDING_CANCELLATION, self::CONFIRMED, self::RESCHEDULED])
                ->orWhere(fn ($review) => $review->where('status', self::PENDING_CONFIRMATION)->whereNotNull('slot_lock_key'));
        });
    }
}
