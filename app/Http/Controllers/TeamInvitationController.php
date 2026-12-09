<?php

namespace App\Http\Controllers;

use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TeamInvitationController extends Controller
{
    /**
     * Show an invitation to the signed-in user, with the reason it cannot be accepted, if any.
     */
    public function show(Request $request, string $token): View
    {
        $invitation = TeamInvitation::with('team.owner')->where('token', $token)->firstOrFail();

        return view('team.invitation', [
            'invitation' => $invitation,
            'problem' => $this->problem($invitation, $request->user()),
        ]);
    }

    /**
     * Join the team. The user's own trackers move into it.
     */
    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = TeamInvitation::with('team.owner')->where('token', $token)->firstOrFail();
        $problem = $this->problem($invitation, $request->user());

        if ($problem !== null) {
            return back()->withErrors(['invitation' => $problem]);
        }

        // A team the user created but nobody joined is dropped, along with its pending invitations.
        $request->user()->ownedTeam?->delete();
        $request->user()->joinTeam($invitation->team, $invitation->role);
        $invitation->delete();

        return to_route('dashboard')->with('status', "{$invitation->team->name} takımına katıldınız.");
    }

    /**
     * Why this user cannot accept the invitation, or null when they can.
     */
    private function problem(TeamInvitation $invitation, User $user): ?string
    {
        return match (true) {
            $invitation->isExpired() => 'Bu davetin süresi dolmuş. Takım yöneticisinden yeni davet isteyin.',
            Str::lower($user->email) !== $invitation->email => 'Bu davet başka bir e-posta adresine gönderilmiş. Davetin gönderildiği adresle giriş yapın.',
            $user->isTeamGuest() => 'Zaten bir takımdasınız. Önce mevcut takımınızdan ayrılın.',
            $user->team_id !== null && $user->team->members()->count() > 1 => 'Kendi takımınızda üyeler var. Başka bir takıma katılmak için önce onları çıkarın.',
            $user->activeSubscription() !== null => 'Aktif bir ücretli aboneliğiniz var. Takıma katılmadan önce Planlar sayfasından iptal edin.',
            default => null,
        };
    }
}
