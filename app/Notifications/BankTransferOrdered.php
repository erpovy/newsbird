<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells admins a customer placed a bank transfer order that needs checking against the bank account.
 */
class BankTransferOrdered extends Notification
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
        $order = $this->subscription;
        $amount = number_format($order->amount / 100, 0, ',', '.');

        return (new MailMessage)
            ->subject("Yeni havale siparişi: {$order->bank_reference}")
            ->greeting('Merhaba!')
            ->line("{$order->user->name} ({$order->user->email}) {$order->plan->name} planı için {$order->months} aylık havale siparişi verdi.")
            ->line("Beklenen tutar: {$amount} ₺ · Açıklama kodu: {$order->bank_reference}")
            ->line('Para hesaba geçince siparişi onaylayın.')
            ->action('Havaleleri aç', route('admin.bank-transfers.index'))
            ->salutation(config('app.name'));
    }
}
