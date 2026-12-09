<?php

namespace App\Models;

use App\Enums\TrackerInterval;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'price_monthly', 'iyzico_pricing_plan_reference', 'max_trackers', 'max_members', 'min_interval_hours', 'has_archive_search', 'features', 'is_default', 'sort_order'])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_monthly' => 'integer',
            'max_trackers' => 'integer',
            'max_members' => 'integer',
            'min_interval_hours' => 'integer',
            'has_archive_search' => 'boolean',
            'features' => 'array',
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * The plan new users are placed on.
     */
    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->first();
    }

    /**
     * @return list<TrackerInterval>
     */
    public function allowedIntervals(): array
    {
        return TrackerInterval::allowedFor($this->min_interval_hours);
    }

    /**
     * Whether the plan can be bought online through iyzico.
     */
    public function isPurchasable(): bool
    {
        return $this->price_monthly > 0 && filled($this->iyzico_pricing_plan_reference);
    }

    /**
     * Whether the plan unlocks searching news published on past dates.
     */
    public function allowsArchiveSearch(): bool
    {
        return (bool) $this->has_archive_search;
    }

    /**
     * Price formatted for display, e.g. "149 ₺".
     */
    public function formattedPrice(): string
    {
        if ($this->price_monthly === 0) {
            return 'Ücretsiz';
        }

        return number_format($this->price_monthly / 100, 0, ',', '.').' ₺';
    }
}
