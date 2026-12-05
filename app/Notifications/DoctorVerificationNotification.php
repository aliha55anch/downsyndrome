<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DoctorVerificationNotification extends Notification
{
    use Queueable;

    public function __construct(public string $title, public string $message, public string $url) {}

    public function via(object $notifiable): array { return ['database', 'mail']; }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title.' · Little Steps')
            ->view('emails.action', [
                'brandName' => config('app.name', 'Little Steps'),
                'title' => $this->title,
                'eyebrow' => 'DOCTOR VERIFICATION',
                'intro' => $this->message,
                'actionLabel' => 'Open verification dashboard',
                'actionUrl' => $this->url,
                'safetyText' => 'For your account security, Little Steps will never ask for your password by email.',
            ]);
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'message' => $this->message, 'url' => $this->url];
    }
}
