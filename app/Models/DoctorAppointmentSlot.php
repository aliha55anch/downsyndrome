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

    protected $fillable = ['doctor_profile_id', 'consultation_option_id', 'starts_at', 'ends_at', 'timezone', 'seats', 'meeting_url', 'clinic_location', 'status'];

    protected function casts(): array
    {
        return ['starts_at' => UtcDateTime::class, 'ends_at' => UtcDateTime::class];
    }

    public function doctorProfile(): BelongsTo { return $this->belongsTo(DoctorProfile::class); }
    public function consultationOption(): BelongsTo { return $this->belongsTo(DoctorConsultationOption::class); }
    public function appointment(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(Appointment::class, 'doctor_appointment_slot_id'); }
    public function appointments(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Appointment::class, 'doctor_appointment_slot_id'); }

    /** Seats taken by confirmed bookings and by payments still inside their reservation window. */
    public function seatsTaken(?int $ignoreAppointmentId = null, ?int $ignoreHoldId = null): int
    {
        $appointments = $this->appointments()->holdingSeat()
            ->when($ignoreAppointmentId, fn ($q) => $q->where('id', '!=', $ignoreAppointmentId))->count();
        $holds = AppointmentSlotHold::where('doctor_appointment_slot_id', $this->id)
            ->where('status', AppointmentSlotHold::HELD)->where('expires_at', '>', now('UTC'))
            ->when($ignoreHoldId, fn ($q) => $q->where('id', '!=', $ignoreHoldId))->count();

        return $appointments + $holds;
    }

    public function seatsLeft(?int $ignoreAppointmentId = null, ?int $ignoreHoldId = null): int
    {
        return max(0, (int) $this->seats - $this->seatsTaken($ignoreAppointmentId, $ignoreHoldId));
    }

    /** SQL fragment for "seats still free", usable in WHERE clauses on this table. */
    public static function seatsLeftSql(): string
    {
        return "(doctor_appointment_slots.seats - (select count(*) from appointments where appointments.doctor_appointment_slot_id = doctor_appointment_slots.id and (appointments.status in ('pending_cancellation','confirmed','rescheduled') or (appointments.status = 'pending_confirmation' and appointments.slot_lock_key is not null) or (appointments.status = 'pending_payment' and appointments.hold_expires_at > ?))) - (select count(*) from appointment_slot_holds where appointment_slot_holds.doctor_appointment_slot_id = doctor_appointment_slots.id and appointment_slot_holds.status = 'held' and appointment_slot_holds.expires_at > ?))";
    }

    public function localStartsAt(): CarbonImmutable { return CarbonImmutable::parse($this->getRawOriginal('starts_at'), 'UTC')->setTimezone($this->timezone); }
    public function localEndsAt(): CarbonImmutable { return CarbonImmutable::parse($this->getRawOriginal('ends_at'), 'UTC')->setTimezone($this->timezone); }
}
