<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityRecommendation extends Model
{
    protected $fillable = ['doctor_profile_id', 'patient_user_id', 'activity_id', 'note'];

    public function doctorProfile(): BelongsTo { return $this->belongsTo(DoctorProfile::class); }
    public function patient(): BelongsTo { return $this->belongsTo(User::class, 'patient_user_id'); }
    public function activity(): BelongsTo { return $this->belongsTo(Activity::class); }
}
