<?php

namespace App\Models;

use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Everyone on the team, the owner included.
     *
     * @return HasMany<User, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<TeamInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(TeamInvitation::class);
    }

    /**
     * Seats the owner's plan allows, the owner included.
     */
    public function seatLimit(): int
    {
        return $this->owner->currentPlan()->max_members;
    }

    /**
     * Seats taken by members plus invitations that can still be accepted.
     */
    public function seatsUsed(): int
    {
        return $this->members()->count() + $this->invitations()->where('expires_at', '>', now())->count();
    }

    /**
     * Whether another person may be invited.
     */
    public function hasFreeSeat(): bool
    {
        return $this->seatsUsed() < $this->seatLimit();
    }
}
