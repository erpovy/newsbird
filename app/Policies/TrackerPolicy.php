<?php

namespace App\Policies;

use App\Models\Tracker;
use App\Models\User;

class TrackerPolicy
{
    /**
     * Determine whether the user can view the tracker and its articles.
     */
    public function view(User $user, Tracker $tracker): bool
    {
        return $user->account()->id === $tracker->user_id;
    }

    /**
     * Determine whether the user can create trackers under their plan.
     */
    public function create(User $user): bool
    {
        return $user->canCreateTracker();
    }

    /**
     * Determine whether the user can update the tracker.
     */
    public function update(User $user, Tracker $tracker): bool
    {
        return $user->account()->id === $tracker->user_id;
    }

    /**
     * Determine whether the user can delete the tracker.
     */
    public function delete(User $user, Tracker $tracker): bool
    {
        return $user->account()->id === $tracker->user_id;
    }
}
