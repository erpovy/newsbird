<x-layouts.admin title="Kullanıcılar">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Kayıtlı kullanıcılar <span class="text-white/40 tabular-nums">({{ $users->total() }})</span></h1>

    <form method="GET" class="glass-strong mt-6 flex gap-2 !rounded-3xl p-3" role="search">
        <label for="q" class="sr-only">Ad veya e-posta ara</label>
        <input id="q" name="q" type="search" value="{{ $search }}" placeholder="Ad veya e-posta…" class="input !py-2.5">
        <button class="btn-primary">Ara</button>
    </form>

    <div class="glass mt-6 overflow-x-auto p-2">
        <table class="w-full text-left text-sm">
            <thead class="text-[11px] tracking-wide text-white/50 uppercase">
                <tr>
                    <th class="px-4 py-3">Kullanıcı</th>
                    <th class="px-4 py-3">Kayıt</th>
                    <th class="px-4 py-3">Görev</th>
                    <th class="px-4 py-3">Abonelik</th>
                    <th class="px-4 py-3">Plan</th>
                    <th class="px-4 py-3"><span class="sr-only">İşlemler</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/[0.06]">
                @foreach ($users as $user)
                    @php($isSelf = auth()->user()->is($user))
                    @php($canManage = ! $user->is_super_admin || auth()->user()->is_super_admin)
                    <tr @class(['opacity-60' => $user->suspended_at])>
                        <td class="px-4 py-3">
                            <span class="block font-medium text-white">
                                <a href="{{ route('admin.users.show', $user) }}" class="hover:underline">{{ $user->name }}</a>
                                @if ($user->is_super_admin)<span class="chip ml-1 !py-0">superadmin</span>@elseif ($user->is_admin)<span class="chip ml-1 !py-0">admin</span>@endif
                                @if ($user->suspended_at)<span class="chip chip-paused ml-1 !py-0">askıda</span>@endif
                            </span>
                            <span class="block text-xs text-white/50">{{ $user->email }} @unless ($user->email_verified_at)· doğrulanmadı @endunless</span>
                        </td>
                        <td class="px-4 py-3 text-white/60">{{ $user->created_at->format('d.m.Y') }}</td>
                        <td class="px-4 py-3 text-white/80 tabular-nums">{{ $user->trackers_count }}</td>
                        <td class="px-4 py-3 text-xs">
                            @if ($subscription = $user->latestSubscription)
                                <span class="block text-white/80">{{ $subscription->plan->name }} · {{ $subscription->status->label() }}</span>
                                @if ($subscription->current_period_end)
                                    <span class="block text-white/45">{{ $subscription->current_period_end->format('d.m.Y') }}'e kadar</span>
                                @endif
                            @else
                                <span class="text-white/40">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if ($canManage)
                            <form method="POST" action="{{ route('admin.users.update', $user) }}" class="flex gap-2">
                                @csrf @method('PATCH')
                                <label for="plan-{{ $user->id }}" class="sr-only">Plan</label>
                                <select id="plan-{{ $user->id }}" name="plan_id" class="input !w-36 !py-1.5 !text-xs">
                                    @foreach ($plans as $plan)
                                        <option value="{{ $plan->id }}" @selected(($user->plan_id ?? $defaultPlanId) === $plan->id)>{{ $plan->name }}</option>
                                    @endforeach
                                </select>
                                <button class="btn-glass btn-sm">Kaydet</button>
                            </form>
                            @else
                                <span class="text-xs text-white/40">{{ $user->currentPlan()->name }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if (! $isSelf && $canManage)
                                <div class="flex justify-end gap-1.5">
                                    <form method="POST" action="{{ route('admin.users.admin', $user) }}"
                                          onsubmit="return confirm('{{ $user->is_admin ? 'Yöneticilik kaldırılsın mı?' : 'Bu kullanıcı yönetici yapılsın mı?' }}')">
                                        @csrf @method('PATCH')
                                        <button class="btn-glass btn-sm">{{ $user->is_admin ? 'Admini kaldır' : 'Admin yap' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.users.suspension', $user) }}"
                                          @unless ($user->suspended_at) onsubmit="return confirm('Kullanıcı askıya alınsın mı? Oturumu kapanır ve görevleri durur. Aktif aboneliği varsa ödemesi devam eder.')" @endunless>
                                        @csrf @method('PATCH')
                                        <button class="btn-glass btn-sm">{{ $user->suspended_at ? 'Etkinleştir' : 'Askıya al' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                          onsubmit="return confirm({{ Js::from($user->email.' kalıcı olarak silinsin mi? Görevleri ve haber geçmişi de silinir, aktif aboneliği iptal edilir. Bu işlem geri alınamaz.') }})">
                                        @csrf @method('DELETE')
                                        <button class="btn-danger btn-sm">Sil</button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
</x-layouts.admin>
