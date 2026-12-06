<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Doctors choose their specialties from this list; without it the profile form has nothing to select. */
    private const NAMES = [
        'Pediatrics', 'Child development', 'Pediatric cardiology', 'Genetics', 'Speech and language therapy',
        'Occupational therapy', 'Physiotherapy', 'Child psychology', 'Nutrition and dietetics', 'Audiology',
        'Ophthalmology', 'Ear, nose and throat (ENT)',
    ];

    public function up(): void
    {
        foreach (self::NAMES as $name) {
            $key = mb_strtolower($name);
            if (! DB::table('medical_specialties')->where('name_key', $key)->exists()) {
                DB::table('medical_specialties')->insert(['name' => $name, 'name_key' => $key, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Specialties may already be linked to doctors, so they are left in place.
    }
};
