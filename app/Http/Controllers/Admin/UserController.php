<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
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
            'users' => User::query()
                ->with('plan')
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

        $user->update($data);

        return back()->with('status', "{$user->email} kullanıcısının planı güncellendi.");
    }
}
