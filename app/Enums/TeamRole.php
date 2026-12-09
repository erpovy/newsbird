<?php

namespace App\Enums;

enum TeamRole: string
{
    /** Pays for the plan, holds the shared trackers and manages roles. */
    case Owner = 'owner';
    /** Invites and removes members. */
    case Admin = 'admin';
    case Member = 'member';

    /**
     * Human readable label shown in the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Sahip',
            self::Admin => 'Yönetici',
            self::Member => 'Üye',
        };
    }

    /**
     * Whether this role may invite and remove members.
     */
    public function managesMembers(): bool
    {
        return $this !== self::Member;
    }
}
