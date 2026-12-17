<?php

namespace App\Services;

use App\Models\AppointmentEmail;
use App\Models\ConsultationRequestEmail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Mail\Message;
use RuntimeException;
use InvalidArgumentException;

class GoogleAppsScriptMailer
{
    /**
     * Mailers that deliver the outbox through Laravel Mail, mapped to the config key holding their API key.
     * Any other mailer falls back to the Google Apps Script web app.
     */
    private const API_MAILERS = [
        'resend' => ['services.resend.api_key', 'RESEND_API_KEY', 'Resend'],
        'brevo' => ['services.brevo.key', 'BREVO_API_KEY', 'Brevo'],
    ];

    public function isConfigured(): bool
    {
        if ($mailer = self::API_MAILERS[config('mail.default')] ?? null) {
            return filled(config($mailer[0]));
        }

        return filled(config('services.google_apps_script.web_app_url'))
            && filled(config('services.google_apps_script.shared_secret'));
    }

    public function sendAppointmentMessage(AppointmentEmail $message): bool
    {
        $message->loadMissing(['appointment.patient', 'appointment.doctorProfile.user', 'recipient']);
        $this->validateRecipient($message->recipient?->email, $message->id, 'appointment');
        $appointment = $message->appointment;
        $snapshot = $message->snapshot ?? [];
        $logoUrl = config('mail.logo_url');
        if ($logoUrl && ! str_starts_with(strtolower((string) $logoUrl), 'https://')) $logoUrl = null;
        $html = view('emails.appointment', [
            'message' => $message, 'appointment' => $appointment, 'snapshot' => $snapshot,
            'brandName' => config('app.name', 'Little Steps'), 'logoUrl' => $logoUrl,
        ])->render();
        $payload = [
            'event_key' => $message->event_key,
            'to' => $message->recipient->email,
            'sender_name' => config('mail.from.name', config('app.name', 'Little Steps')),
            'reply_to' => config('mail.reply_to.address'),
            'subject' => $this->subject($message->email_type),
            'html' => $html,
            'text' => trim(preg_replace('/\\s+/', ' ', strip_tags($html)) ?? ''),
        ];
        $this->deliver($payload, $message->id, 'appointment');
        $message->update(['status' => 'accepted', 'sent_at' => now(), 'last_error' => null]);
        return true;
    }

    public function sendConsultationRequestMessage(ConsultationRequestEmail $message): bool
    {
        $message->loadMissing(['consultationRequest.patient', 'consultationRequest.doctorProfile.user', 'recipient']);
        $this->validateRecipient($message->recipient?->email, $message->id, 'consultation request');
        $snapshot = $message->snapshot ?? [];
        $logoUrl = config('mail.logo_url');
        if ($logoUrl && ! str_starts_with(strtolower((string) $logoUrl), 'https://')) $logoUrl = null;
        $html = view('emails.consultation-request', [
            'message' => $message,
            'snapshot' => $snapshot,
            'brandName' => config('app.name', 'Little Steps'),
            'logoUrl' => $logoUrl,
        ])->render();
        $payload = [
            'event_key' => $message->event_key,
            'to' => $message->recipient->email,
            'sender_name' => config('mail.from.name', config('app.name', 'Little Steps')),
            'reply_to' => config('mail.reply_to.address'),
            'subject' => $this->subject($message->email_type),
            'html' => $html,
            'text' => trim(preg_replace('/\\s+/', ' ', strip_tags($html)) ?? ''),
        ];
        $this->deliver($payload, $message->id, 'consultation request');
        $message->update(['status' => 'accepted', 'sent_at' => now(), 'last_error' => null]);
        return true;
    }

    private function subject(string $type): string
    {
        return match (true) {
            $type === 'consultation_request_received' => 'Consultation request receipt',
            $type === 'consultation_payment_succeeded' => 'Consultation payment receipt',
            $type === 'booking_initiated' => 'Appointment checkout started',
            $type === 'appointment_confirmed' => 'Your appointment is confirmed',
            $type === 'payment_failed' => 'Appointment payment needs attention',
            $type === 'payment_succeeded' => 'Your appointment payment is confirmed',
            $type === 'payment_requires_review' => 'Your appointment payment needs review',
            str_starts_with($type, 'payment_refunded') => 'Appointment payment refund confirmed',
            $type === 'appointment_cancelled' => 'Appointment update: cancelled',
            $type === 'cancellation_requested' => 'Appointment cancellation requested',
            $type === 'cancellation_approved' => 'Appointment cancellation approved',
            $type === 'cancellation_rejected' => 'Appointment cancellation request update',
            $type === 'refund_processing' => 'Your appointment refund was sent to Safepay',
            $type === 'refund_failed' => 'Your appointment refund is delayed',
            $type === 'refund_rejected' => 'Appointment refund decision',
            $type === 'prescription_published' => 'A digital prescription is available',
            $type === 'appointment_rescheduled' => 'Appointment update: new time',
            in_array($type, ['reminder_24h', 'reminder_1h'], true) => 'Appointment reminder',
            $type === 'payment_review' => 'Appointment payment needs review',
            $type === 'meeting_link_added' => 'Your consultation link is ready',
            default => 'Little Steps appointment update',
        };
    }

    private function validateRecipient(?string $email, int $outboxId, string $messageType): void
    {
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL)) return;

        Log::warning('Email outbox recipient is missing or invalid.', ['outbox_id' => $outboxId, 'message_type' => $messageType]);
        throw new InvalidArgumentException('The email recipient address is invalid.');
    }

    private function deliver(array $payload, int $outboxId, string $messageType): void
    {
        if ($mailer = self::API_MAILERS[config('mail.default')] ?? null) {
            [$keyConfig, $keyEnv, $label] = $mailer;
            if (! filled(config($keyConfig))) {
                Log::error($label.' email is selected but its API key is missing.', ['outbox_id' => $outboxId]);
                throw new RuntimeException($label.' email delivery is selected but '.$keyEnv.' is not configured.');
            }

            try {
                Mail::send([], [], function (Message $message) use ($payload): void {
                    $message->to($payload['to'])
                        ->from(config('mail.from.address'), $payload['sender_name'])
                        ->subject($payload['subject']);
                    if (filled($payload['reply_to'] ?? null)) $message->replyTo($payload['reply_to']);
                    $message->getSymfonyMessage()->html($payload['html'])->text($payload['text']);
                });
            } catch (\Throwable $exception) {
                Log::warning($label.' rejected or failed an email request.', [
                    'outbox_id' => $outboxId,
                    'message_type' => $messageType,
                    'exception' => get_class($exception),
                ]);
                throw $exception;
            }

            return;
        }

        $url = (string) config('services.google_apps_script.web_app_url');
        $secret = (string) config('services.google_apps_script.shared_secret');
        if ($url === '' || $secret === '') {
            Log::error('Email delivery is not configured for the selected mailer.', ['outbox_id' => $outboxId, 'message_type' => $messageType]);
            throw new RuntimeException('Configure Brevo, Resend or Google Apps Script email delivery before sending outbox messages.');
        }

        $payloadJson = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $response = Http::acceptJson()->asJson()->connectTimeout(8)->timeout(30)->post($url, [
            'payload' => $payloadJson,
            'signature' => hash_hmac('sha256', $payloadJson, $secret),
        ]);
        if (! $response->successful() || $response->json('ok') !== true) {
            Log::warning('Google Apps Script email relay did not accept a message.', [
                'outbox_id' => $outboxId,
                'http_status' => $response->status(),
            ]);
            throw new RuntimeException('The configured email relay did not accept the message (HTTP '.$response->status().').');
        }
    }
}
