<x-layouts.app title="Müşteriler">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Müşteriler</h1>

    <form method="GET" class="glass-strong mt-6 flex gap-2 !rounded-3xl p-3" role="search">
        <label for="q" class="sr-only">Ad veya e-posta ara</label>
        <input id="q" name="q" type="search" value="{{ $search }}" placeholder="Ad veya e-posta…" class="input !py-2.5">
        <button class="btn-primary">Ara</button>
    </form>

    <div class="glass mt-6 overflow-x-auto p-2">
        <table class="w-full text-left text-sm">
            <thead class="text-[11px] tracking-wide text-white/50 uppercase">
                <tr><th class="px-4 py-3">Kullanıcı</th><th class="px-4 py-3">Kayıt</th><th class="px-4 py-3">Görev</th><th class="px-4 py-3">Plan</th></tr>
            </thead>
            <tbody class="divide-y divide-white/[0.06]">
                @foreach ($users as $user)
                    <tr>
                        <td class="px-4 py-3">
                            <span class="block font-medium text-white">{{ $user->name }} @if ($user->is_admin)<span class="chip ml-1 !py-0">admin</span>@endif</span>
                            <span class="block text-xs text-white/50">{{ $user->email }} @unless ($user->email_verified_at)· doğrulanmadı @endunless</span>
                        </td>
                        <td class="px-4 py-3 text-white/60">{{ $user->created_at->format('d.m.Y') }}</td>
                        <td class="px-4 py-3 text-white/80 tabular-nums">{{ $user->trackers_count }}</td>
                        <td class="px-4 py-3">
                            <form method="POST" action="{{ route('admin.users.update', $user) }}" class="flex gap-2">
                                @csrf @method('PATCH')
                                <label for="plan-{{ $user->id }}" class="sr-only">Plan</label>
                                <select id="plan-{{ $user->id }}" name="plan_id" class="input !w-36 !py-1.5 !text-xs">
                                    @foreach ($plans as $plan)
                                        <option value="{{ $plan->id }}" @selected($user->currentPlan()->id === $plan->id)>{{ $plan->name }}</option>
                                    @endforeach
                                </select>
                                <button class="btn-glass btn-sm">Kaydet</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
</x-layouts.app>
