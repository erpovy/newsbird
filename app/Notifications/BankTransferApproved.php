<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BankTransferApproved extends Notification
{
    public function __construct(public Subscription $subscription) {}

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
        $amount = number_format($this->subscription->amount / 100, 0, ',', '.');

        return (new MailMessage)
            ->subject('Havaleniz onaylandı')
            ->greeting('Merhaba!')
            ->line("{$this->subscription->bank_reference} kodlu {$amount} ₺ tutarındaki havaleniz onaylandı.")
            ->line("{$this->subscription->plan->name} planınız {$this->subscription->current_period_end->format('d.m.Y')} tarihine kadar açık.")
            ->line('Süre dolmadan yeniden havale yaparak planınızı uzatabilirsiniz.')
            ->action('Panele git', route('dashboard'))
            ->salutation('Saygılarımızla, '.config('app.name'));
    }
}
