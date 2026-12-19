<?php

use App\Jobs\SendAppointmentEmail;
use App\Jobs\SendConsultationRequestEmail;
use App\Models\Appointment;
use App\Models\AppointmentEmail;
use App\Models\ConsultationRequestEmail;
use App\Services\AppointmentBookingService;
use App\Services\AppointmentEmailDispatcher;
use App\Services\GoogleAppsScriptMailer;
use App\Support\OutboxDelivery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('app:info', function () {
    $this->comment(config('app.name'));
})->purpose('Display the application name');

Artisan::command('appointments:expire-pending', function (AppointmentBookingService $booking): void {
    $expired = $booking->expireOverdue();
    $this->info("Released {$expired} unpaid appointment reservations whose payment time ran out.");
})->purpose('Release appointment slots whose payment window has expired');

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
    // Rows still marked queued after 15 minutes lost their worker; pick recent ones up again, but never send day-old news.
    $due = fn ($query) => $query->where('attempts', '<', 10)->where(fn ($rows) => $rows
        ->whereIn('status', ['pending', 'failed'])
        ->orWhere(fn ($stuck) => $stuck->where('status', 'queued')->whereBetween('updated_at', [now()->subDay(), now()->subMinutes(15)])));
    foreach ([AppointmentEmail::class => SendAppointmentEmail::class, ConsultationRequestEmail::class => SendConsultationRequestEmail::class] as $model => $job) {
        $model::query()->where($due)->orderBy('id')->limit(100)->get()->each(function ($message) use ($model, $job, $due): void {
            $claimed = $model::whereKey($message->id)->where($due)->update(['status' => 'queued', 'last_error' => null, 'updated_at' => now()]);
            if ($claimed) {
                OutboxDelivery::send(new $job($message->id));
            }
        });
    }
    $this->info('Pending appointment and consultation request email messages processed.');
})->purpose('Dispatch pending appointment email outbox rows');

Schedule::command('appointments:expire-pending')->everyMinute()->withoutOverlapping();
Schedule::command('appointments:send-reminders')->everyMinute()->withoutOverlapping();
Schedule::command('appointments:dispatch-email-outbox')->everyFiveMinutes()->withoutOverlapping();
