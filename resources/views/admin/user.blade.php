<x-layouts.admin :title="$user->name">
    @php($lira = fn (int $kurus): string => number_format($kurus / 100, 2, ',', '.').' ₺')

    <a href="{{ route('admin.users.index') }}" class="text-sm text-white/50 hover:text-white">← Kullanıcılar</a>
    <h1 class="mt-2 text-3xl font-semibold tracking-tight text-white">
        {{ $user->name }}
        @if ($user->is_super_admin)<span class="chip ml-1 !py-0 align-middle">superadmin</span>@elseif ($user->is_admin)<span class="chip ml-1 !py-0 align-middle">admin</span>@endif
        @if ($user->suspended_at)<span class="chip chip-paused ml-1 !py-0 align-middle">askıda</span>@endif
    </h1>
    <p class="mt-1 text-sm text-white/50">{{ $user->email }} · {{ $user->created_at->format('d.m.Y H:i') }} tarihinde kayıt oldu</p>

    @if ($errors->any())
        <div class="glass mt-4 p-4 text-sm text-rose-300" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-12">
        <div class="space-y-6 lg:col-span-8">
            <section class="glass-strong p-5" aria-labelledby="account-heading">
                <h2 id="account-heading" class="text-sm font-semibold text-white">Hesap</h2>
                <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs text-white/45">E-posta doğrulaması</dt><dd class="text-white/85">{{ $user->email_verified_at?->format('d.m.Y H:i') ?? 'Doğrulanmadı' }}</dd></div>
                    <div><dt class="text-xs text-white/45">İki adımlı doğrulama</dt><dd class="text-white/85">{{ $user->two_factor_confirmed_at ? 'Açık' : 'Kapalı' }}</dd></div>
                    <div><dt class="text-xs text-white/45">Plan</dt><dd class="text-white/85">{{ $user->currentPlan()->name }}</dd></div>
                    <div>
                        <dt class="text-xs text-white/45">Abonelik</dt>
                        <dd class="text-white/85">
                            @if ($subscription = $user->latestSubscription)
                                {{ $subscription->plan->name }} · {{ $subscription->status->label() }}@if ($subscription->current_period_end) · {{ $subscription->current_period_end->format('d.m.Y') }}'e kadar @endif
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    <div><dt class="text-xs text-white/45">Takım</dt><dd class="text-white/85">{{ $user->team ? $user->team->name.' · '.$user->team_role?->label() : '—' }}</dd></div>
                    <div><dt class="text-xs text-white/45">Askıya alınma</dt><dd class="text-white/85">{{ $user->suspended_at?->format('d.m.Y H:i') ?? '—' }}</dd></div>
                </dl>
            </section>

            <section class="glass p-5" aria-labelledby="trackers-heading">
                <h2 id="trackers-heading" class="text-sm font-semibold text-white">Arama görevleri <span class="text-white/40 tabular-nums">({{ $user->trackers_count }})</span></h2>
                @if ($trackers->isEmpty())
                    <p class="mt-3 text-sm text-white/45">Görev yok.</p>
                @else
                    <ul class="mt-3 divide-y divide-white/[0.06] text-sm">
                        @foreach ($trackers as $tracker)
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-2.5">
                                <span class="font-medium text-white">“{{ $tracker->query }}” @unless ($tracker->is_active)<span class="chip chip-paused ml-1 !py-0">durduruldu</span>@endunless</span>
                                <span class="text-xs text-white/50">{{ $tracker->interval_hours->value }} saatte bir · {{ $tracker->articles_count }} haber · son tarama {{ $tracker->last_run_at?->diffForHumans() ?? 'hiç' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="glass p-5" aria-labelledby="searches-heading">
                <h2 id="searches-heading" class="text-sm font-semibold text-white">Tarihli aramalar <span class="text-white/40 tabular-nums">({{ $user->archive_searches_count }})</span></h2>
                @if ($archiveSearches->isEmpty())
                    <p class="mt-3 text-sm text-white/45">Tarihli arama yok.</p>
                @else
                    <ul class="mt-3 divide-y divide-white/[0.06] text-sm">
                        @foreach ($archiveSearches as $search)
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-2.5">
                                <span class="text-white">“{{ $search->query }}”</span>
                                <span class="text-xs text-white/50">{{ $search->from_date->format('d.m.Y') }} – {{ $search->to_date->format('d.m.Y') }} · {{ $search->created_at->format('d.m.Y H:i') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="glass p-5" aria-labelledby="billing-heading">
                <h2 id="billing-heading" class="text-sm font-semibold text-white">Abonelikler ve ödemeler</h2>
                @if ($subscriptions->isEmpty() && $payments->isEmpty())
                    <p class="mt-3 text-sm text-white/45">Ödeme kaydı yok.</p>
                @endif
                <ul class="mt-3 divide-y divide-white/[0.06] text-sm">
                    @foreach ($subscriptions as $subscription)
                        <li class="flex flex-wrap items-baseline justify-between gap-2 py-2.5">
                            <span class="text-white">{{ $subscription->plan->name }} · {{ $subscription->payment_method?->label() }}</span>
                            <span class="text-xs text-white/50">{{ $subscription->status->label() }} · {{ $subscription->created_at->format('d.m.Y') }}</span>
                        </li>
                    @endforeach
                    @foreach ($payments as $payment)
                        <li class="flex flex-wrap items-baseline justify-between gap-2 py-2.5">
                            <span class="text-white">{{ $payment->plan_name }} · {{ $lira($payment->amount) }}</span>
                            <span class="text-xs text-white/50">{{ $payment->status->label() }} · {{ $payment->created_at->format('d.m.Y H:i') }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>

            @if ($activity !== null)
                <section class="glass p-5" aria-labelledby="activity-heading">
                    <div class="flex items-baseline justify-between gap-2">
                        <h2 id="activity-heading" class="text-sm font-semibold text-white">Son işlemler</h2>
                        <a href="{{ route('admin.activity.index', ['q' => $user->email]) }}" class="text-xs text-white/50 hover:text-white">Tümü</a>
                    </div>
                    @include('admin.partials.activity-list', ['logs' => $activity, 'showUser' => false])
                </section>
            @endif
        </div>

        <aside class="space-y-6 lg:col-span-4" aria-label="Kullanıcıyı düzenle">
            @if ($canManage)
                <section class="glass-strong p-5">
                    <h2 class="text-sm font-semibold text-white">Bilgileri düzenle</h2>
                    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="mt-4 space-y-4">
                        @csrf @method('PATCH')
                        <div>
                            <label for="name" class="field-label">Ad soyad</label>
                            <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required maxlength="255" class="input">
                            @error('name')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="email" class="field-label">E-posta</label>
                            <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required maxlength="255" class="input">
                            @error('email')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <label class="flex items-center justify-between gap-4 text-sm text-white/80">
                            E-posta doğrulandı
                            <input type="hidden" name="email_verified" value="0">
                            <input type="checkbox" name="email_verified" value="1" class="switch" @checked(old('email_verified', $user->email_verified_at !== null))>
                        </label>
                        <div>
                            <label for="plan_id" class="field-label">Plan</label>
                            <select id="plan_id" name="plan_id" class="input">
                                @foreach ($plans as $plan)
                                    <option value="{{ $plan->id }}" @selected((int) old('plan_id', $user->plan_id ?? $defaultPlanId) === $plan->id)>{{ $plan->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn-primary w-full">Kaydet</button>
                    </form>
                </section>

                <section class="glass p-5">
                    <h2 class="text-sm font-semibold text-white">Şifre</h2>
                    <p class="mt-1 text-xs text-white/50">Şifreyi siz görmez ve belirlemezsiniz; kullanıcıya sıfırlama linki gider.</p>
                    <form method="POST" action="{{ route('admin.users.password-reset', $user) }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn-glass w-full">Şifre sıfırlama linki gönder</button>
                    </form>
                </section>

                @can('super-admin')
                    @unless (auth()->user()->is($user))
                        <section class="glass p-5">
                            <h2 class="text-sm font-semibold text-white">Superadmin</h2>
                            <p class="mt-1 text-xs text-white/50">Superadminler aktivite panelini görür ve diğer yöneticileri yönetir.</p>
                            <form method="POST" action="{{ route('admin.users.super-admin', $user) }}" class="mt-3"
                                  onsubmit="return confirm('{{ $user->is_super_admin ? 'Superadminlik kaldırılsın mı?' : 'Bu kullanıcı superadmin yapılsın mı?' }}')">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn-glass w-full">{{ $user->is_super_admin ? 'Superadminliği kaldır' : 'Superadmin yap' }}</button>
                            </form>
                        </section>
                    @endunless
                @endcan
            @else
                <p class="glass p-5 text-sm text-white/55">Bu bir superadmin hesabı; yalnızca superadminler değiştirebilir.</p>
            @endif
        </aside>
    </div>
</x-layouts.admin>
