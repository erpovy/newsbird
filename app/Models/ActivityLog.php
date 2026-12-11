<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'user_email', 'action', 'method', 'path', 'status', 'details', 'ip', 'user_agent'])]
class ActivityLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Days a log row is kept before the daily prune deletes it. */
    public const RETENTION_DAYS = 90;

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * Readable names of logged routes; unlisted routes show their route name.
     *
     * @var array<string, string>
     */
    public const LABELS = [
        'login.store' => 'Giriş yaptı',
        'two-factor.login.store' => 'İki adımlı doğrulamayla giriş yaptı',
        'logout' => 'Çıkış yaptı',
        'register.store' => 'Kayıt oldu',
        'password.update' => 'Şifresini sıfırladı',
        'user-password.update' => 'Şifresini değiştirdi',
        'user-profile-information.update' => 'Profilini güncelledi',
        'verification.send' => 'Doğrulama e-postası istedi',
        'two-factor.enable' => 'İki adımlı doğrulamayı açtı',
        'two-factor.confirm' => 'İki adımlı doğrulamayı onayladı',
        'two-factor.disable' => 'İki adımlı doğrulamayı kapattı',
        'two-factor.regenerate-recovery-codes' => 'Kurtarma kodlarını yeniledi',
        'account.destroy' => 'Hesabını sildi',
        'trackers.store' => 'Görev oluşturdu',
        'trackers.update' => 'Görevi güncelledi',
        'trackers.destroy' => 'Görevi sildi',
        'articles.archive' => 'Tarihli arama yaptı',
        'articles.archive.pdf' => 'Arama sonuçlarını PDF indirdi',
        'articles.archive.destroy' => 'Tarihli aramayı sildi',
        'billing.start' => 'Ödeme başlattı',
        'billing.upgrade' => 'Planını yükseltti',
        'billing.cancel' => 'Aboneliğini iptal etti',
        'billing.bank-transfer.store' => 'Havale siparişi verdi',
        'billing.bank-transfer.destroy' => 'Havale siparişini iptal etti',
        'team.invitations.store' => 'Takıma davet gönderdi',
        'team.invitations.accept' => 'Takım davetini kabul etti',
        'team.invitations.destroy' => 'Takım davetini geri aldı',
        'team.members.update' => 'Takım üyesinin rolünü değiştirdi',
        'team.members.destroy' => 'Takımdan üye çıkardı',
        'team.leave' => 'Takımdan ayrıldı',
        'admin.users.update' => 'Yönetim: kullanıcıyı düzenledi',
        'admin.users.admin' => 'Yönetim: yöneticilik değiştirdi',
        'admin.users.super-admin' => 'Yönetim: superadminlik değiştirdi',
        'admin.users.suspension' => 'Yönetim: askıya alma değiştirdi',
        'admin.users.destroy' => 'Yönetim: kullanıcı sildi',
        'admin.users.password-reset' => 'Yönetim: şifre sıfırlama linki gönderdi',
        'admin.sources.store' => 'Yönetim: kaynak ekledi',
        'admin.sources.update' => 'Yönetim: kaynağı açtı/kapattı',
        'admin.sources.destroy' => 'Yönetim: kaynak sildi',
        'admin.plans.update' => 'Yönetim: planı güncelledi',
        'admin.settings.brief' => 'Yönetim: yapay zekâ özetini değiştirdi',
        'admin.settings.payments' => 'Yönetim: ödeme ayarlarını değiştirdi',
        'admin.bank-transfers.approve' => 'Yönetim: havaleyi onayladı',
        'admin.bank-transfers.reject' => 'Yönetim: havaleyi reddetti',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'details' => 'array',
            'status' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->action] ?? $this->action;
    }
}
