<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Builder;

class DoctorProfile extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SUSPENDED = 'suspended';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_SUSPENDED,
    ];

    protected $fillable = [
        'phone', 'professional_title', 'specialty', 'qualification', 'institution',
        'years_experience', 'consultation_fee', 'workplace', 'city', 'biography', 'license_number',
        'issuing_authority', 'license_expires_at', 'status', 'submitted_at',
        'reviewed_at', 'reviewed_by', 'rejection_reason', 'suspension_reason',
        'profile_photo_path', 'workplace_address', 'languages', 'timezone', 'is_public', 'availability_published_at',
    ];

    protected function casts(): array
    {
        return ['license_expires_at' => 'date', 'deletion_requested_at' => 'datetime', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'availability_published_at' => 'immutable_datetime', 'languages' => 'array', 'is_public' => 'boolean', 'consultation_fee' => 'decimal:2'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function documents(): HasMany { return $this->hasMany(DoctorVerificationDocument::class); }
    public function currentDocuments(): HasMany { return $this->documents()->where('is_current', true); }
    public function history(): HasMany { return $this->hasMany(DoctorVerificationEvent::class)->latest(); }
    public function qualifications(): HasMany { return $this->hasMany(DoctorQualification::class)->orderBy('sort_order')->orderBy('id'); }
    public function consultationOptions(): HasMany { return $this->hasMany(DoctorConsultationOption::class); }
    public function availabilityPeriods(): HasMany { return $this->hasMany(DoctorAvailabilityPeriod::class)->orderBy('day_of_week')->orderBy('starts_at'); }
    public function unavailablePeriods(): HasMany { return $this->hasMany(DoctorUnavailablePeriod::class)->orderBy('starts_at'); }
    public function specialties(): BelongsToMany { return $this->belongsToMany(MedicalSpecialty::class, 'doctor_profile_specialty')->orderBy('name'); }
    public function appointments(): HasMany { return $this->hasMany(Appointment::class); }
    public function appointmentSlots(): HasMany { return $this->hasMany(DoctorAppointmentSlot::class); }
    public function consultationRequests(): HasMany { return $this->hasMany(ConsultationRequest::class); }

    public function scopePubliclyBookable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED)
            ->where('is_public', true)
            ->whereNull('deletion_requested_at')
            ->whereHas('user', fn (Builder $users) => $users->where('role', User::ROLE_APPROVED_DOCTOR));
    }

    public function isPubliclyBookable(): bool
    {
        return $this->status === self::STATUS_APPROVED && $this->is_public && $this->deletion_requested_at === null && $this->user?->role === User::ROLE_APPROVED_DOCTOR;
    }

    public function hasPublishedAvailability(): bool
    {
        return $this->availability_published_at !== null
            || $this->appointmentSlots()->where('status', DoctorAppointmentSlot::OPEN)->where('starts_at', '>', now('UTC'))->exists();
    }

    /** Professional details an administrator needs before an application can be submitted. */
    public const REQUIRED_PROFILE_FIELDS = [
        'phone' => 'phone number',
        'professional_title' => 'professional title',
        'specialty' => 'medical specialty',
        'qualification' => 'professional qualification',
        'institution' => 'university or institution',
        'years_experience' => 'years of experience',
        'city' => 'city',
        'license_number' => 'medical registration number',
        'issuing_authority' => 'issuing authority',
    ];

    public const REQUIRED_DOCUMENTS = [
        'license' => 'medical license document',
        'qualification' => 'qualification certificate',
    ];

    /** Every document a doctor can upload, in the order it is listed. Only REQUIRED_DOCUMENTS must be supplied. */
    public const DOCUMENT_LABELS = [
        'license' => 'Medical license',
        'qualification' => 'Qualification certificate',
        'additional' => 'Additional certificate',
    ];

    /** True once the doctor has sent the application for administrator review at least once. */
    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    /** Status shown to the doctor: not_submitted, pending, under_review, approved, rejected or suspended. */
    public function verificationState(): string
    {
        return $this->status === self::STATUS_PENDING && ! $this->isSubmitted() ? 'not_submitted' : $this->status;
    }

    public function verificationLabel(): string
    {
        return match ($this->verificationState()) {
            'not_submitted' => 'Not submitted',
            self::STATUS_PENDING => 'Pending review',
            self::STATUS_UNDER_REVIEW => 'Under review',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_SUSPENDED => 'Suspended',
            default => ucwords(str_replace('_', ' ', (string) $this->status)),
        };
    }

    /** @return list<string> Profile details still needed, without the documents. */
    public function missingProfileFields(): array
    {
        $missing = [];
        foreach (self::REQUIRED_PROFILE_FIELDS as $field => $label) {
            if (blank($this->{$field}) && $this->{$field} !== 0) {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    /** @return list<string> Human-readable items still needed before the application can be submitted. */
    public function missingRequirements(): array
    {
        $missing = $this->missingProfileFields();
        $documents = $this->currentDocuments()->whereIn('document_type', array_keys(self::REQUIRED_DOCUMENTS))->get()->keyBy('document_type');
        foreach (self::REQUIRED_DOCUMENTS as $type => $label) {
            if (! isset($documents[$type])) {
                $missing[] = $label;
            } elseif ($documents[$type]->status === 'rejected') {
                $missing[] = 'replacement for rejected '.$label;
            }
        }

        return $missing;
    }
}
