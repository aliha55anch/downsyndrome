<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityCategory extends Model
{
    protected $fillable = ['name', 'normalized_name', 'is_predefined'];

    protected function casts(): array
    {
        return ['is_predefined' => 'boolean'];
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'category_id');
    }
}
