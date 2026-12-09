<?php

namespace App\Actions;

use App\Models\User;
use App\Services\Iyzico\IyzicoException;
use App\Services\Iyzico\IyzicoGateway;
use Illuminate\Support\Facades\DB;

class DeleteUser
{
    public function __construct(private IyzicoGateway $iyzico) {}

    /**
     * Delete an account with everything tied to it, cancelling any recurring charge first.
     * Trackers, articles, archive searches and subscriptions go with the user via cascading foreign keys.
     *
     * @throws IyzicoException when the subscription cannot be cancelled; the user is then kept.
     */
    public function handle(User $user): void
    {
        $subscription = $user->activeSubscription();

        if ($subscription !== null) {
            $this->iyzico->cancel($subscription->iyzico_subscription_reference);
        }

        DB::transaction(function () use ($user): void {
            // An owner's team and shared trackers go with them; members fall back to their own accounts.
            $user->ownedTeam?->members()->whereKeyNot($user->id)->get()->each(fn (User $member) => $member->leaveTeam());

            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->delete();
        });
    }
}
