<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            // Empty for activities created by administrators.
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_status', 30)->nullable()->index();
            $table->text('review_note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('activity_recommendations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['doctor_profile_id', 'patient_user_id', 'activity_id'], 'activity_recommendation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_recommendations');
        Schema::table('activities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('author_id');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropIndex(['review_status']);
            $table->dropColumn(['review_status', 'review_note', 'submitted_at', 'reviewed_at']);
        });
    }
};
