<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** A message shown in the notification bell only. */
class InAppNotification extends Notification
{
    public function __construct(public readonly string $title, public readonly string $message, public readonly string $url) {}

    public function via(object $notifiable): array { return ['database']; }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->title, 'message' => $this->message, 'url' => $this->url];
    }
}
