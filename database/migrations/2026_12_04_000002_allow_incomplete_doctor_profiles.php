<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Doctors now create an account first and complete their professional profile
 * afterwards, so these details can be empty until the application is submitted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->string('phone', 30)->nullable()->change();
            $table->string('professional_title', 120)->nullable()->change();
            $table->string('specialty', 120)->nullable()->change();
            $table->string('qualification', 180)->nullable()->change();
            $table->string('institution', 180)->nullable()->change();
            $table->unsignedTinyInteger('years_experience')->nullable()->change();
            $table->string('city', 120)->nullable()->change();
            $table->string('license_number', 120)->nullable()->change();
            $table->string('issuing_authority', 180)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Intentionally irreversible for data safety: incomplete profiles may now exist.
    }
};
