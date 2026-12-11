<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController extends Controller
{
    /**
     * Every recorded user action, newest first; only super admins reach this page.
     */
    public function __invoke(Request $request): View
    {
        $search = trim((string) $request->query('q'));

        return view('admin.activity', [
            'search' => $search,
            'logs' => ActivityLog::query()
                ->with('user:id')
                ->when($search !== '', fn ($query) => $query->where(
                    fn ($q) => $q->where('user_email', 'like', "%{$search}%")->orWhere('action', 'like', "%{$search}%")
                ))
                ->latest('id')
                ->paginate(50)
                ->withQueryString(),
        ]);
    }
}
