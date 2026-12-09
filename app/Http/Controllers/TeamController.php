<?php

namespace App\Http\Controllers;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\TeamInvitationSent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TeamController extends Controller
{
    /**
     * Show the team's members, pending invitations and seat usage.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $team = $user->team;

        return view('team.index', [
            'user' => $user,
            'team' => $team,
            'members' => $team?->members()->orderBy('joined_team_at')->orderBy('id')->get() ?? collect(),
            'invitations' => $team?->invitations()->where('expires_at', '>', now())->latest()->get() ?? collect(),
            'seatLimit' => $user->currentPlan()->max_members,
            'seatsUsed' => $team?->seatsUsed() ?? 1,
            'canInvite' => $team === null ? $user->currentPlan()->max_members > 1 : $user->managesTeam(),
            'invitableRoles' => $this->invitableRoles($user),
        ]);
    }

    /**
     * Invite someone by e-mail. The owner's first invitation creates the team.
     */
    public function invite(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->team_id === null ? $user->currentPlan()->max_members > 1 : $user->managesTeam(), 403);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(array_map(fn (TeamRole $role) => $role->value, $this->invitableRoles($user)))],
        ], ['role.in' => 'Bu rolde davet gönderme yetkiniz yok.']);

        $email = Str::lower($data['email']);
        $team = $user->team ?? $this->createTeam($user);

        if ($team->members()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Bu kişi zaten takımınızda.']);
        }

        $existing = $team->invitations()->where('email', $email)->first();

        if ($existing === null && ! $team->hasFreeSeat()) {
            throw ValidationException::withMessages(['email' => 'Planınızdaki tüm koltuklar dolu. Daha fazla üye için planınızı yükseltin.']);
        }

        $invitation = $team->invitations()->updateOrCreate(['email' => $email], [
            'role' => $data['role'],
            'token' => Str::random(64),
            'expires_at' => now()->addDays(TeamInvitation::VALID_DAYS),
        ]);

        Notification::route('mail', $email)->notify(new TeamInvitationSent($invitation));

        return to_route('team.index')->with('status', "{$email} adresine davet gönderildi.");
    }

    /**
     * Withdraw a pending invitation.
     */
    public function revoke(Request $request, TeamInvitation $invitation): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->managesTeam() && $invitation->team_id === $user->team_id, 403);

        $invitation->delete();

        return back()->with('status', 'Davet geri alındı.');
    }

    /**
     * Make a member an admin or back. Only the owner decides roles.
     */
    public function updateRole(Request $request, User $member): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->team_role === TeamRole::Owner && $this->isGuestOf($member, $user), 403);

        $data = $request->validate(['role' => ['required', Rule::in([TeamRole::Admin->value, TeamRole::Member->value])]]);
        $member->forceFill(['team_role' => $data['role']])->save();

        return back()->with('status', "{$member->name} artık {$member->team_role->label()}.");
    }

    /**
     * Remove someone from the team. Admins may only remove plain members.
     */
    public function remove(Request $request, User $member): RedirectResponse
    {
        $user = $request->user();
        $mayRemove = $user->team_role === TeamRole::Owner || $member->team_role === TeamRole::Member;
        abort_unless($user->managesTeam() && $this->isGuestOf($member, $user) && $mayRemove, 403);

        $member->leaveTeam();

        return back()->with('status', "{$member->name} takımdan çıkarıldı.");
    }

    /**
     * Leave the team; the owner cannot leave their own team.
     */
    public function leave(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isTeamGuest(), 403);

        $user->leaveTeam();

        return to_route('dashboard')->with('status', 'Takımdan ayrıldınız. Kendi hesabınızın planına döndünüz.');
    }

    private function createTeam(User $owner): Team
    {
        $team = $owner->ownedTeam()->create(['name' => $owner->name.' takımı']);
        $owner->forceFill(['team_id' => $team->id, 'team_role' => TeamRole::Owner, 'joined_team_at' => now()])->save();

        return $team;
    }

    /**
     * Whether the member is on the user's team and is not its owner.
     */
    private function isGuestOf(User $member, User $user): bool
    {
        return $member->team_id === $user->team_id && $member->team_role !== TeamRole::Owner;
    }

    /**
     * Roles this user may hand out: owners pick admin or member, admins only member.
     *
     * @return list<TeamRole>
     */
    private function invitableRoles(User $user): array
    {
        return $user->team_role === TeamRole::Admin ? [TeamRole::Member] : [TeamRole::Admin, TeamRole::Member];
    }
}
