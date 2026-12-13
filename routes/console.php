<?php

use App\Jobs\SendAppointmentEmail;
use App\Jobs\SendConsultationRequestEmail;
use App\Models\Appointment;
use App\Models\AppointmentEmail;
use App\Models\ConsultationRequestEmail;
use App\Models\AppointmentSlotHold;
use App\Models\DoctorAppointmentSlot;
use App\Models\PaymentTransaction;
use App\Services\AppointmentBookingService;
use App\Services\AppointmentEmailDispatcher;
use App\Services\GoogleAppsScriptMailer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('app:info', function () {
    $this->comment(config('app.name'));
})->purpose('Display the application name');

Artisan::command('appointments:expire-pending', function (AppointmentBookingService $booking): void {
    $expired = $booking->expireOverdue();
    $this->info("Released {$expired} unpaid seat reservations whose payment time ran out.");
})->purpose('Release seats whose 3-minute payment window has expired');

Artisan::command('appointments:send-reminders', function (): void {
    $dispatcher = app(AppointmentEmailDispatcher::class);
    $appointments = Appointment::with(['patient', 'doctorProfile.user', 'payments'])
        ->whereIn('status', [Appointment::CONFIRMED, Appointment::RESCHEDULED])
        ->where('starts_at', '>', now('UTC'))->where('starts_at', '<=', now('UTC')->addHours(25))->lazyById(100);
    foreach ($appointments as $appointment) {
        $minutes = now('UTC')->diffInMinutes($appointment->startsAtUtc(), false);
        $column = $minutes <= 90 ? 'reminder_1h_sent_at' : ($minutes <= 1440 ? 'reminder_24h_sent_at' : null);
        if (! $column || $appointment->{$column}) {
            continue;
        }
        $claimed = Appointment::whereKey($appointment->id)->whereNull($column)->update([$column => now('UTC')]);
        if ($claimed) {
            $dispatcher->dispatch($appointment->fresh(), $column === 'reminder_1h_sent_at' ? 'reminder_1h' : 'reminder_24h');
        }
    }
    $this->info('Appointment reminder scan complete.');
})->purpose('Queue timezone-aware appointment reminders without duplicates');

Artisan::command('appointments:dispatch-email-outbox', function (GoogleAppsScriptMailer $mailer): void {
    if (! $mailer->isConfigured()) {
        $this->warn('The selected email provider is not configured; email outboxes remain pending.');

        return;
    }
    AppointmentEmail::whereIn('status', ['pending', 'failed'])->orderBy('id')->limit(100)->get()->each(function ($message): void {
        $claimed = AppointmentEmail::whereKey($message->id)->whereIn('status', ['pending', 'failed'])->update(['status' => 'queued', 'last_error' => null]);
        if ($claimed) {
            SendAppointmentEmail::dispatch($message->id)->afterCommit();
        }
    });
    ConsultationRequestEmail::whereIn('status', ['pending', 'failed'])->orderBy('id')->limit(100)->get()->each(function ($message): void {
        $claimed = ConsultationRequestEmail::whereKey($message->id)->whereIn('status', ['pending', 'failed'])->update(['status' => 'queued', 'last_error' => null]);
        if ($claimed) {
            SendConsultationRequestEmail::dispatch($message->id)->afterCommit();
        }
    });
    $this->info('Pending appointment and consultation request email messages queued.');
})->purpose('Dispatch pending appointment email outbox rows');

Schedule::command('appointments:expire-pending')->everyMinute()->withoutOverlapping();
Schedule::command('appointments:send-reminders')->everyMinute()->withoutOverlapping();
Schedule::command('appointments:dispatch-email-outbox')->everyFiveMinutes()->withoutOverlapping();
