<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->string('check_in_code', 16)->nullable()->unique()->after('meeting_link');
        });

        // Give already-confirmed in-person bookings a code so the doctor can match them too.
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        DB::table('appointments')
            ->where('consultation_type', 'in_person')
            ->whereIn('status', ['confirmed', 'rescheduled', 'pending_cancellation'])
            ->whereNull('check_in_code')->pluck('id')->each(function ($id) use ($alphabet): void {
                do {
                    $code = 'LS-'.collect(range(1, 6))->map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)])->implode('');
                } while (DB::table('appointments')->where('check_in_code', $code)->exists());
                DB::table('appointments')->where('id', $id)->update(['check_in_code' => $code]);
            });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropUnique(['check_in_code']);
            $table->dropColumn('check_in_code');
        });
    }
};
