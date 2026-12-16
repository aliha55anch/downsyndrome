<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * One doctor + one time slot + one patient + one appointment.
 *
 * Existing bookings are never deleted or cancelled. A slot that already holds more than one
 * active booking is kept as it is (it now simply shows as booked) and each of its appointments
 * gets a "legacy_shared_slot_kept" history entry so admins can find and follow up on them.
 */
return new class extends Migration
{
    private const ACTIVE = ['pending_cancellation', 'confirmed', 'rescheduled'];

    public function up(): void
    {
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');

        DB::table('doctor_appointment_slots')->orderBy('id')->select(['id', 'doctor_profile_id'])
            ->chunk(200, function ($slots) use ($now): void {
                foreach ($slots as $slot) {
                    $active = DB::table('appointments')->where('doctor_appointment_slot_id', $slot->id)
                        ->where(fn ($q) => $q->whereIn('status', self::ACTIVE)
                            ->orWhere(fn ($r) => $r->where('status', 'pending_confirmation')->whereNotNull('slot_lock_key'))
                            ->orWhere(fn ($p) => $p->where('status', 'pending_payment')->where('hold_expires_at', '>', $now)))
                        ->orderBy('id')->get(['id', 'doctor_profile_id', 'starts_at', 'slot_lock_key']);

                    if ($active->count() > 1) {
                        $ids = $active->pluck('id')->all();
                        foreach ($ids as $id) {
                            DB::table('appointment_events')->insert([
                                'appointment_id' => $id, 'event_type' => 'legacy_shared_slot_kept',
                                'details' => json_encode(['doctor_appointment_slot_id' => $slot->id, 'appointments_in_slot' => $ids,
                                    'note' => 'Booked under the old multi-seat system. Kept unchanged when slots became one patient each.']),
                                'created_at' => $now,
                            ]);
                        }
                        Log::warning('Appointment slot has more than one active booking from the multi-seat system; all were kept.', ['slot_id' => $slot->id, 'appointment_ids' => $ids]);
                        continue;
                    }

                    // A single booking moves from its seat key to the doctor-and-time key used from now on.
                    $only = $active->first();
                    if ($only && is_string($only->slot_lock_key) && str_starts_with($only->slot_lock_key, 'slot:')) {
                        $key = 'doctor:'.$only->doctor_profile_id.':'.CarbonImmutable::parse($only->starts_at, 'UTC')->format('YmdHis');
                        if (! DB::table('appointments')->where('slot_lock_key', $key)->exists()) {
                            DB::table('appointments')->where('id', $only->id)->update(['slot_lock_key' => $key]);
                        }
                    }
                }
            });

        // Short review holds made with per-seat keys simply end; the parent can select the time again.
        DB::table('appointment_slot_holds')->where('status', 'held')->where('slot_lock_key', 'like', 'slot:%')
            ->update(['status' => 'expired', 'slot_lock_key' => null, 'updated_at' => $now]);

        if (Schema::hasColumn('doctor_appointment_slots', 'seats')) {
            Schema::table('doctor_appointment_slots', fn (Blueprint $table) => $table->dropColumn('seats'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('doctor_appointment_slots', 'seats')) {
            Schema::table('doctor_appointment_slots', function (Blueprint $table): void {
                $table->unsignedSmallInteger('seats')->default(1)->after('timezone');
            });
        }
        // Give slots that kept several bookings enough seats to hold them again.
        DB::table('appointment_events')->where('event_type', 'legacy_shared_slot_kept')->get(['details'])
            ->map(fn ($event) => json_decode((string) $event->details, true))
            ->filter(fn ($details) => is_array($details) && isset($details['doctor_appointment_slot_id']))
            ->unique('doctor_appointment_slot_id')
            ->each(fn ($details) => DB::table('doctor_appointment_slots')->where('id', $details['doctor_appointment_slot_id'])
                ->update(['seats' => max(1, count($details['appointments_in_slot'] ?? []))]));
    }
};
