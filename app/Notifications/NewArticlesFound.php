<?php

namespace App\Notifications;

use App\Models\Article;
use App\Models\Tracker;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class NewArticlesFound extends Notification
{
    /**
     * Maximum number of articles listed in one e-mail; the rest are on the dashboard.
     */
    public const MAX_LISTED = 20;

    /**
     * @param  Collection<int, Article>  $articles
     */
    public function __construct(public Tracker $tracker, public Collection $articles) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("“{$this->tracker->query}” için {$this->articles->count()} yeni haber")
            ->markdown('mail.new-articles', [
                'tracker' => $this->tracker,
                'articles' => $this->articles->take(self::MAX_LISTED),
                'remaining' => max(0, $this->articles->count() - self::MAX_LISTED),
                'url' => route('trackers.show', $this->tracker),
            ]);
    }
}
