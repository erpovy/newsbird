<?php

namespace App\Notifications;

use App\Models\TeamInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TeamInvitationSent extends Notification
{
    use Queueable;

    public function __construct(public TeamInvitation $invitation) {}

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
        $team = $this->invitation->team;

        return (new MailMessage)
            ->subject("{$team->owner->name} sizi ".config('app.name').' takımına davet etti')
            ->greeting('Merhaba!')
            ->line("{$team->owner->name}, sizi \"{$team->name}\" takımına {$this->invitation->role->label()} olarak davet etti.")
            ->line('Takımdaki haber takiplerini birlikte kullanacak, hangi takiplerden e-posta alacağınızı kendiniz seçeceksiniz.')
            ->action('Daveti görüntüle', route('team.invitations.show', $this->invitation->token))
            ->line('Hesabınız yoksa bu e-posta adresiyle kayıt olun. Davet '.TeamInvitation::VALID_DAYS.' gün geçerlidir.')
            ->salutation('Saygılarımızla, '.config('app.name'));
    }
}
