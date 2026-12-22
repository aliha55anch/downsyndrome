<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = ['patient_name', 'patient_age', 'patient_sex', 'patient_weight', 'allergies', 'symptoms', 'investigations'];

    public function up(): void
    {
        Schema::table('appointment_prescriptions', function (Blueprint $table): void {
            $table->string('patient_name', 150)->nullable()->after('patient_user_id');
            $table->string('patient_age', 40)->nullable()->after('patient_name');
            $table->string('patient_sex', 20)->nullable()->after('patient_age');
            $table->string('patient_weight', 40)->nullable()->after('patient_sex');
            $table->text('allergies')->nullable()->after('patient_weight');
            $table->text('symptoms')->nullable()->after('allergies');
            $table->text('investigations')->nullable()->after('medicines');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_prescriptions', function (Blueprint $table): void {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
