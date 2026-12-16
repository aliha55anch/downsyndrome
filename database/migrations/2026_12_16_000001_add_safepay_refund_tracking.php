<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tracks each refund request the website sends to Safepay after an admin approves it.
        Schema::table('appointment_refund_cases', function (Blueprint $table): void {
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->unsignedSmallInteger('attempt_count')->default(0)->after('status');
            $table->timestamp('last_attempt_at')->nullable()->after('attempt_count');
            $table->string('provider_state', 60)->nullable()->after('provider_reference');
            $table->string('failure_reason', 255)->nullable()->after('provider_state');
        });

        // Links a verified Safepay refund to the refund case it settled.
        Schema::table('payment_refunds', function (Blueprint $table): void {
            $table->foreignId('appointment_refund_case_id')->nullable()->after('payment_transaction_id')
                ->constrained('appointment_refund_cases')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('appointment_refund_case_id');
        });
        Schema::table('appointment_refund_cases', function (Blueprint $table): void {
            $table->dropColumn(['approved_at', 'attempt_count', 'last_attempt_at', 'provider_state', 'failure_reason']);
        });
    }
};
