<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class User extends Authenticatable implements MustVerifyEmail
{
    public const ROLE_PARENT = 'parent';

    public const ROLE_PENDING_DOCTOR = 'pending_doctor';

    public const ROLE_APPROVED_DOCTOR = 'approved_doctor';

    public const ROLE_ADMIN = 'admin';

    /** Delegated administration account: may only open the portal areas explicitly granted to it. */
    public const ROLE_STAFF = 'staff';

    /** A deleted doctor account. Not assignable, and matches no portal. */
    public const ROLE_CLOSED = 'closed';

    public const ROLES = [
        self::ROLE_PARENT,
        self::ROLE_PENDING_DOCTOR,
        self::ROLE_APPROVED_DOCTOR,
        self::ROLE_ADMIN,
        self::ROLE_STAFF,
    ];

    /**
     * Admin portal areas that an administrator can grant to a staff account.
     * Managing users and granting access is intentionally not grantable.
     */
    public const PERMISSIONS = [
        'consultations' => 'Consultation management (requests, appointments and refunds)',
        'doctors' => 'Doctor management and verification',
        'activities' => 'Activities',
        'messages' => 'Contact messages',
    ];

    use Notifiable;

    protected $fillable = [
        'first_name',
        'last_name',
        'name',
        'email',
        'password',
    ];

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isStaff(): bool
    {
        return $this->role === self::ROLE_STAFF;
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(UserPermission::class);
    }

    /** @return list<string> */
    public function grantedPermissions(): array
    {
        if (! $this->isStaff()) {
            return [];
        }

        return $this->relationLoaded('permissions')
            ? $this->permissions->pluck('permission')->intersect(array_keys(self::PERMISSIONS))->values()->all()
            : $this->permissions()->whereIn('permission', array_keys(self::PERMISSIONS))->pluck('permission')->all();
    }

    /** Administrators hold every permission; staff hold only what was granted; everyone else holds none. */
    public function hasPermission(string $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->isStaff() && in_array($permission, $this->grantedPermissions(), true);
    }

    public function canAccessAdminPortal(): bool
    {
        return $this->isAdmin() || ($this->isStaff() && $this->grantedPermissions() !== []);
    }

    public function parentProfile(): HasOne
    {
        return $this->hasOne(ParentProfile::class);
    }

    public function doctorProfile(): HasOne
    {
        return $this->hasOne(DoctorProfile::class);
    }

    public function patientAppointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'patient_user_id');
    }

    public function sentAppointmentPayments(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'payer_user_id');
    }

    public function doctorVerificationEvents(): HasMany
    {
        return $this->hasMany(DoctorVerificationEvent::class, 'actor_id');
    }

    public function reviewedDoctorProfiles(): HasMany
    {
        return $this->hasMany(DoctorProfile::class, 'reviewed_by');
    }

    public function reviewedDoctorDocuments(): HasMany
    {
        return $this->hasMany(DoctorVerificationDocument::class, 'reviewed_by');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Child::class);
    }

    public function activityProgress(): HasMany
    {
        return $this->hasMany(ActivityProgress::class);
    }

    public function activityEnrollments(): HasMany
    {
        return $this->hasMany(ActivityEnrollment::class);
    }

    public function activitySectionProgress(): HasMany
    {
        return $this->hasMany(ActivitySectionProgress::class);
    }

    public function activityProgressEvents(): HasMany
    {
        return $this->hasMany(ActivityProgressEvent::class);
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'closed_at' => 'datetime',
            'email_change_token_expires_at' => 'datetime',
            'deletion_token_expires_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
