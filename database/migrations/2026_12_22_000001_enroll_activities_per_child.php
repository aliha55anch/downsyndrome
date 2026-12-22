<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The new index is added first because MySQL needs one on user_id for the foreign key.
        Schema::table('activity_enrollments', function (Blueprint $table): void {
            $table->unique(['user_id', 'child_id', 'activity_id'], 'activity_enrollment_child_unique');
        });
        Schema::table('activity_enrollments', function (Blueprint $table): void {
            $table->dropUnique('activity_enrollment_user_unique');
        });

        // Enrollments saved without a child belong to the family's first child.
        foreach (DB::table('activity_enrollments')->whereNull('child_id')->get() as $enrollment) {
            $childId = DB::table('children')->where('user_id', $enrollment->user_id)->orderBy('id')->value('id');
            if ($childId) {
                DB::table('activity_enrollments')->where('id', $enrollment->id)->update(['child_id' => $childId]);
            }
        }

        // Work already saved without an enrollment keeps showing on the family's progress page.
        foreach (DB::table('activity_progress')->whereNotNull('child_id')->get() as $progress) {
            $key = ['user_id' => $progress->user_id, 'child_id' => $progress->child_id, 'activity_id' => $progress->activity_id];
            if (DB::table('activity_enrollments')->where($key)->exists() || ! DB::table('children')->where('id', $progress->child_id)->exists()) {
                continue;
            }
            $percent = (int) $progress->progress_percent;
            DB::table('activity_enrollments')->insert($key + [
                'status' => $percent >= 100 ? 'completed' : 'in_progress',
                'progress_percent' => $percent,
                'enrolled_at' => $progress->created_at ?? now(),
                'started_at' => $progress->created_at ?? now(),
                'completed_at' => $percent >= 100 ? ($progress->updated_at ?? now()) : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('activity_enrollments', function (Blueprint $table): void {
            $table->unique(['user_id', 'activity_id'], 'activity_enrollment_user_unique');
        });
        Schema::table('activity_enrollments', function (Blueprint $table): void {
            $table->dropUnique('activity_enrollment_child_unique');
        });
    }
};
