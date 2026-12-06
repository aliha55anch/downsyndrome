<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Number of parents who can book the same dated slot. Existing slots keep their single seat.
        Schema::table('doctor_appointment_slots', function (Blueprint $table): void {
            $table->unsignedSmallInteger('seats')->default(1)->after('timezone');
        });
    }

    public function down(): void
    {
        Schema::table('doctor_appointment_slots', fn (Blueprint $table) => $table->dropColumn('seats'));
    }
};
