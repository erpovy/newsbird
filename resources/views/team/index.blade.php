<x-layouts.app title="Takım">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Takım</h1>
    <p class="mt-2 max-w-2xl text-sm text-white/55">
        Takımdaki herkes aynı haber takiplerini görür ve yönetir. Her üye, hangi takiplerden e-posta alacağını kendi seçer.
    </p>

    @if ($team === null && ! $canInvite)
        <section class="glass mt-6 p-6 sm:p-7" aria-labelledby="upsell-heading">
            <h2 id="upsell-heading" class="text-lg font-semibold text-white">Takım planına geçin</h2>
            <p class="mt-1 text-sm text-white/55">{{ $user->currentPlan()->name }} planı tek kişiliktir. Ekip arkadaşlarınızla takip paylaşmak için çok üyeli bir plana geçin.</p>
            <a href="{{ route('plans.index') }}" class="btn-primary btn-sm mt-5">Planları gör</a>
        </section>
    @else
        <div class="mt-6 grid gap-6 lg:grid-cols-12">
            <section class="glass p-2 lg:col-span-7" aria-labelledby="members-heading">
                <div class="flex items-baseline justify-between px-4 pt-3">
                    <h2 id="members-heading" class="text-lg font-semibold text-white">{{ $team?->name ?? 'Takımınız' }}</h2>
                    <span class="text-sm text-white/55 tabular-nums">{{ $seatsUsed }} / {{ $seatLimit }} koltuk</span>
                </div>

                <ul class="mt-2 divide-y divide-white/[0.06]">
                    @forelse ($members as $member)
                        <li class="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium text-white">{{ $member->name }} @if ($member->is($user))<span class="text-white/45">(siz)</span>@endif</p>
                                <p class="truncate text-xs text-white/50">{{ $member->email }}</p>
                            </div>

                            @if ($user->team_role === \App\Enums\TeamRole::Owner && ! $member->is($user))
                                <form method="POST" action="{{ route('team.members.update', $member) }}">
                                    @csrf @method('PATCH')
                                    <label for="role-{{ $member->id }}" class="sr-only">{{ $member->name }} rolü</label>
                                    <select id="role-{{ $member->id }}" name="role" class="input !w-auto !py-1.5 text-xs" onchange="this.form.submit()">
                                        @foreach ([\App\Enums\TeamRole::Admin, \App\Enums\TeamRole::Member] as $role)
                                            <option value="{{ $role->value }}" @selected($member->team_role === $role)>{{ $role->label() }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            @else
                                <span @class(['chip', 'chip-live' => $member->team_role === \App\Enums\TeamRole::Owner])>{{ $member->team_role->label() }}</span>
                            @endif

                            @if ($user->managesTeam() && ! $member->is($user) && $member->team_role !== \App\Enums\TeamRole::Owner
                                && ($user->team_role === \App\Enums\TeamRole::Owner || $member->team_role === \App\Enums\TeamRole::Member))
                                <form method="POST" action="{{ route('team.members.destroy', $member) }}" onsubmit="return confirm('{{ $member->name }} takımdan çıkarılsın mı?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-danger btn-sm">Çıkar</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="px-4 py-3 text-sm text-white/55">Henüz kimseyi davet etmediniz. İlk davetle takımınız oluşur.</li>
                    @endforelse

                    @foreach ($invitations as $invitation)
                        <li class="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-white/75">{{ $invitation->email }}</p>
                                <p class="text-xs text-white/45">Davet bekliyor · {{ $invitation->expires_at->format('d.m.Y') }} tarihine kadar geçerli</p>
                            </div>
                            <span class="chip chip-paused">{{ $invitation->role->label() }}</span>
                            @if ($user->managesTeam())
                                <form method="POST" action="{{ route('team.invitations.destroy', $invitation) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-glass btn-sm">Geri al</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>

            <div class="space-y-6 lg:col-span-5">
                @if ($canInvite)
                    <section class="glass-strong p-6" aria-labelledby="invite-heading">
                        <h2 id="invite-heading" class="text-lg font-semibold text-white">Üye davet et</h2>
                        <form method="POST" action="{{ route('team.invitations.store') }}" class="mt-5 space-y-4">
                            @csrf
                            <div>
                                <label for="email" class="field-label">E-posta</label>
                                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="off" class="input">
                                @error('email')<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="role" class="field-label">Rol</label>
                                <select id="role" name="role" class="input">
                                    @foreach ($invitableRoles as $role)
                                        <option value="{{ $role->value }}" @selected(old('role', 'member') === $role->value)>{{ $role->label() }}</option>
                                    @endforeach
                                </select>
                                @error('role')<p class="field-error">{{ $message }}</p>@enderror
                                <p class="mt-1.5 text-xs text-white/45">Yöneticiler üye davet edip çıkarabilir. Faturayı ve rolleri yalnızca sahip yönetir.</p>
                            </div>
                            <button type="submit" class="btn-primary w-full">Davet gönder</button>
                        </form>
                    </section>
                @endif

                @if ($user->isTeamGuest())
                    <section class="glass p-6" aria-labelledby="leave-heading">
                        <h2 id="leave-heading" class="text-lg font-semibold text-white">Takımdan ayrıl</h2>
                        <p class="mt-1 text-sm text-white/55">Ortak takipler takımda kalır. Siz kendi hesabınızın planına dönersiniz.</p>
                        <form method="POST" action="{{ route('team.leave') }}" class="mt-4" onsubmit="return confirm('Takımdan ayrılmak istediğinize emin misiniz?')">
                            @csrf
                            <button type="submit" class="btn-danger btn-sm">Takımdan ayrıl</button>
                        </form>
                    </section>
                @endif
            </div>
        </div>
    @endif
</x-layouts.app>
