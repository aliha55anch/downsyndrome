<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorAppointmentSlot extends Model
{
    public const OPEN = 'open';
    public const BOOKED = 'booked';
    public const CLOSED = 'closed';

    public const STATE_AVAILABLE = 'available';
    public const STATE_RESERVED = 'reserved';
    public const STATE_BOOKED = 'booked';

    protected $fillable = ['doctor_profile_id', 'consultation_option_id', 'starts_at', 'ends_at', 'timezone', 'meeting_url', 'clinic_location', 'status'];

    protected function casts(): array
    {
        return ['starts_at' => UtcDateTime::class, 'ends_at' => UtcDateTime::class];
    }

    public function doctorProfile(): BelongsTo { return $this->belongsTo(DoctorProfile::class); }
    public function consultationOption(): BelongsTo { return $this->belongsTo(DoctorConsultationOption::class); }
    public function appointment(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(Appointment::class, 'doctor_appointment_slot_id'); }
    public function appointments(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Appointment::class, 'doctor_appointment_slot_id'); }

    /**
     * One slot is one appointment for one patient. The state shown to parents and the doctor:
     * booked (an appointment holds it), reserved (a patient is reviewing or paying) or available.
     * Any overlapping booking for the same doctor counts, so online and physical times never collide.
     */
    public function bookingState(?int $ignoreAppointmentId = null, ?int $ignoreHoldId = null): string
    {
        $start = CarbonImmutable::parse($this->getRawOriginal('starts_at'), 'UTC');
        $end = CarbonImmutable::parse($this->getRawOriginal('ends_at'), 'UTC');
        $now = CarbonImmutable::now('UTC');
        $sameTime = fn ($query) => $query->where(fn ($q) => $q->where('doctor_appointment_slot_id', $this->id)
            ->orWhere(fn ($overlap) => $overlap->where('doctor_profile_id', $this->doctor_profile_id)
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)));

        $appointments = Appointment::query()->tap($sameTime)
            ->when($ignoreAppointmentId, fn ($q) => $q->whereKeyNot($ignoreAppointmentId));
        if ((clone $appointments)->firmlyBooked()->exists()) {
            return self::STATE_BOOKED;
        }
        $paying = (clone $appointments)->where('status', Appointment::PENDING_PAYMENT)->where('hold_expires_at', '>', $now)->exists();
        $reviewing = AppointmentSlotHold::query()->tap($sameTime)->where('status', AppointmentSlotHold::HELD)->where('expires_at', '>', $now)
            ->when($ignoreHoldId, fn ($q) => $q->whereKeyNot($ignoreHoldId))->exists();

        return $paying || $reviewing ? self::STATE_RESERVED : self::STATE_AVAILABLE;
    }

    public function isAvailable(?int $ignoreAppointmentId = null, ?int $ignoreHoldId = null): bool
    {
        return $this->bookingState($ignoreAppointmentId, $ignoreHoldId) === self::STATE_AVAILABLE;
    }

    public function localStartsAt(): CarbonImmutable { return CarbonImmutable::parse($this->getRawOriginal('starts_at'), 'UTC')->setTimezone($this->timezone); }
    public function localEndsAt(): CarbonImmutable { return CarbonImmutable::parse($this->getRawOriginal('ends_at'), 'UTC')->setTimezone($this->timezone); }
}
