<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('closed_at')->nullable();
        });
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->timestamp('deletion_requested_at')->nullable()->index();
            $table->text('deletion_reason')->nullable();
            $table->text('deletion_response')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->dropIndex(['deletion_requested_at']);
            $table->dropColumn(['deletion_requested_at', 'deletion_reason', 'deletion_response']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('closed_at');
        });
    }
};
