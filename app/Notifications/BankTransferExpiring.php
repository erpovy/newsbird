<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BankTransferExpiring extends Notification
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
        $endsOn = $this->subscription->current_period_end->format('d.m.Y');

        return (new MailMessage)
            ->subject('Planınızın süresi doluyor')
            ->greeting('Merhaba!')
            ->line("Havale ile ödediğiniz {$this->subscription->plan->name} planınız {$endsOn} tarihinde sona erecek.")
            ->line('Bu tarihe kadar yeniden havale yaparsanız yeni süre mevcut sürenin sonuna eklenir. Ödeme yapılmazsa hesabınız Ücretsiz plana geçer; görevleriniz ve haber arşiviniz korunur.')
            ->action('Planı uzat', route('plans.index'))
            ->salutation('Saygılarımızla, '.config('app.name'));
    }
}
