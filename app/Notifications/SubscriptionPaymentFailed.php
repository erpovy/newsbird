<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionPaymentFailed extends Notification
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
        return (new MailMessage)
            ->subject('Abonelik ödemeniz alınamadı')
            ->greeting('Merhaba!')
            ->line("{$this->subscription->plan->name} aboneliğinizin bu ayki ödemesi kartınızdan çekilemedi.")
            ->line('Hesabınız şimdilik Ücretsiz plana geçirildi; görevleriniz ve haber arşiviniz korunuyor.')
            ->action('Aboneliği yenile', route('plans.index'))
            ->salutation('Saygılarımızla, '.config('app.name'));
    }
}
