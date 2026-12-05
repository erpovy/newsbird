<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Services\Iyzico\IyzicoException;
use App\Services\Iyzico\IyzicoGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
     * Change a user's plan.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', Rule::exists(Plan::class, 'id')],
        ]);

        $user->applyPlan(Plan::find($data['plan_id']));

        return back()->with('status', "{$user->email} kullanıcısının planı güncellendi.");
    }

    /**
     * Grant or revoke administrator rights.
     */
    public function toggleAdmin(Request $request, User $user): RedirectResponse
    {
        $this->ensureNotSelf($request, $user);

        $user->forceFill(['is_admin' => ! $user->is_admin])->save();

        return back()->with('status', $user->is_admin ? "{$user->email} artık yönetici." : "{$user->email} yöneticilikten çıkarıldı.");
    }

    /**
     * Suspend or reinstate an account. Suspended users are logged out and their trackers stop running.
     */
    public function toggleSuspension(Request $request, User $user): RedirectResponse
    {
        $this->ensureNotSelf($request, $user);

        $user->forceFill(['suspended_at' => $user->suspended_at ? null : now()])->save();

        return back()->with('status', $user->suspended_at ? "{$user->email} askıya alındı." : "{$user->email} yeniden etkinleştirildi.");
    }

    /**
     * Delete an account with its trackers and history, cancelling any recurring charge first.
     */
    public function destroy(Request $request, User $user, IyzicoGateway $iyzico): RedirectResponse
    {
        $this->ensureNotSelf($request, $user);

        $subscription = $user->activeSubscription();

        if ($subscription !== null) {
            try {
                $iyzico->cancel($subscription->iyzico_subscription_reference);
            } catch (IyzicoException $e) {
                // Never delete a user whose card would keep being charged.
                return back()->withErrors(['payment' => 'Abonelik iptal edilemediği için kullanıcı silinmedi: '.$e->getMessage()]);
            }
        }

        $user->delete();

        return back()->with('status', "{$user->email} silindi.");
    }

    /**
     * Admins must not lock themselves out.
     */
    private function ensureNotSelf(Request $request, User $user): void
    {
        abort_if($request->user()->is($user), 403, 'Bu işlemi kendi hesabınıza uygulayamazsınız.');
    }
}
