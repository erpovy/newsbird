<?php

namespace App\Http\Controllers\Admin;

use App\Actions\DeleteUser;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\User;
use App\Services\Iyzico\IyzicoException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * List customers with their plan and usage.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));

        return view('admin.users', [
            'search' => $search,
            'plans' => Plan::orderBy('sort_order')->get(),
            'defaultPlanId' => Plan::default()?->id,
            'users' => User::query()
                ->with(['plan', 'latestSubscription.plan'])
                ->withCount('trackers')
                ->when($search !== '', fn ($query) => $query->where(
                    fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")
                ))
                ->latest()
                ->paginate(30)
                ->withQueryString(),
        ]);
    }

    /**
     * Read-only view of a user's account: profile, billing, trackers, searches and, for super admins, recent activity.
     */
    public function show(Request $request, User $user): View
    {
        $user->load(['plan', 'team', 'latestSubscription.plan'])->loadCount(['trackers', 'archiveSearches']);

        return view('admin.user', [
            'user' => $user,
            'plans' => Plan::orderBy('sort_order')->get(),
            'defaultPlanId' => Plan::default()?->id,
            'canManage' => $this->canManage($request, $user),
            'trackers' => $user->trackers()->withCount('articles')->latest()->get(),
            'archiveSearches' => $user->archiveSearches()->latest()->limit(20)->get(['id', 'query', 'from_date', 'to_date', 'created_at']),
            'subscriptions' => $user->subscriptions()->with('plan')->latest('id')->limit(10)->get(),
            'payments' => $user->payments()->latest('id')->limit(20)->get(),
            'activity' => $request->user()->can('super-admin')
                ? ActivityLog::where('user_id', $user->id)->latest('id')->limit(30)->get()
                : null,
        ]);
    }

    /**
     * Change a user's plan, and from the user page also their name, e-mail and verification.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);

        $data = $request->validate([
            'plan_id' => ['sometimes', 'required', Rule::exists(Plan::class, 'id')],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user)],
            'email_verified' => ['sometimes', 'boolean'],
        ]);

        $user->fill(Arr::only($data, ['name', 'email']));

        if (array_key_exists('email_verified', $data)) {
            $user->email_verified_at = $data['email_verified'] ? ($user->email_verified_at ?? now()) : null;
        }

        $user->save();

        if (isset($data['plan_id'])) {
            $user->applyPlan(Plan::find($data['plan_id']));
        }

        return back()->with('status', "{$user->email} güncellendi.");
    }

    /**
     * E-mail the user a password reset link; admins never see or set the password themselves.
     */
    public function sendPasswordReset(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);

        $status = Password::broker()->sendResetLink(['email' => $user->email]);

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', "{$user->email} adresine şifre sıfırlama linki gönderildi.")
            : back()->withErrors(['password' => __($status)]);
    }

    /**
     * Grant or revoke administrator rights. Taking admin away also takes super admin.
     */
    public function toggleAdmin(Request $request, User $user): RedirectResponse
    {
        $this->ensureNotSelf($request, $user);
        $this->ensureCanManage($request, $user);

        $user->forceFill(['is_admin' => ! $user->is_admin, 'is_super_admin' => false])->save();

        return back()->with('status', $user->is_admin ? "{$user->email} artık yönetici." : "{$user->email} yöneticilikten çıkarıldı.");
    }

    /**
     * Grant or revoke super admin rights; super admins are always admins too.
     */
    public function toggleSuperAdmin(Request $request, User $user): RedirectResponse
    {
        $this->ensureNotSelf($request, $user);

        $isSuper = ! $user->is_super_admin;
        $user->forceFill(['is_super_admin' => $isSuper, 'is_admin' => $isSuper || $user->is_admin])->save();

        return back()->with('status', $isSuper ? "{$user->email} artık superadmin." : "{$user->email} superadminlikten çıkarıldı.");
    }

    /**
     * Suspend or reinstate an account. Suspended users are logged out and their trackers stop running.
     */
    public function toggleSuspension(Request $request, User $user): RedirectResponse
    {
        $this->ensureNotSelf($request, $user);
        $this->ensureCanManage($request, $user);

        $user->forceFill(['suspended_at' => $user->suspended_at ? null : now()])->save();

        return back()->with('status', $user->suspended_at ? "{$user->email} askıya alındı." : "{$user->email} yeniden etkinleştirildi.");
    }

    /**
     * Delete an account with its trackers and history, cancelling any recurring charge first.
     */
    public function destroy(Request $request, User $user, DeleteUser $deleteUser): RedirectResponse
    {
        $this->ensureNotSelf($request, $user);
        $this->ensureCanManage($request, $user);

        try {
            $deleteUser->handle($user);
        } catch (IyzicoException $e) {
            // Never delete a user whose card would keep being charged.
            return back()->withErrors(['payment' => 'Abonelik iptal edilemediği için kullanıcı silinmedi: '.$e->getMessage()]);
        }

        return back()->with('status', "{$user->email} silindi.");
    }

    /**
     * Admins must not lock themselves out.
     */
    private function ensureNotSelf(Request $request, User $user): void
    {
        abort_if($request->user()->is($user), 403, 'Bu işlemi kendi hesabınıza uygulayamazsınız.');
    }

    /**
     * Only super admins may change a super admin's account.
     */
    private function canManage(Request $request, User $user): bool
    {
        return ! $user->is_super_admin || $request->user()->is_super_admin;
    }

    private function ensureCanManage(Request $request, User $user): void
    {
        abort_unless($this->canManage($request, $user), 403, 'Superadmin hesaplarını yalnızca superadminler değiştirebilir.');
    }
}
