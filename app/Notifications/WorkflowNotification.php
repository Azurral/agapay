<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** "It is your office's turn": shown under the bell in the header, opening the request or receipt it is about. */
class WorkflowNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $title, public readonly string $body, public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{title: string, body: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }
}
