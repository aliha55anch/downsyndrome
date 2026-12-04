<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPermission extends Model
{
    protected $fillable = ['permission', 'granted_by'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function grantor(): BelongsTo { return $this->belongsTo(User::class, 'granted_by'); }
}
