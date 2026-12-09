<x-layouts.app title="Takım daveti">
    <section class="glass-strong mx-auto max-w-lg p-7 sm:p-9" aria-labelledby="invitation-heading">
        <h1 id="invitation-heading" class="text-2xl font-semibold tracking-tight text-white">Takım daveti</h1>
        <p class="mt-3 text-sm text-white/70">
            <strong class="text-white">{{ $invitation->team->owner->name }}</strong>, sizi
            <strong class="text-white">{{ $invitation->team->name }}</strong> takımına
            <strong class="text-white">{{ $invitation->role->label() }}</strong> olarak davet etti.
        </p>
        <p class="mt-3 text-sm text-white/55">
            Katıldığınızda takımın planını ve takiplerini kullanırsınız. Mevcut takipleriniz takıma taşınır.
        </p>

        @error('invitation')<p class="field-error mt-5">{{ $message }}</p>@enderror

        @if ($problem)
            <p class="glass-inset mt-6 p-4 text-sm text-white/75">{{ $problem }}</p>
        @else
            <form method="POST" action="{{ route('team.invitations.accept', $invitation->token) }}" class="mt-6">
                @csrf
                <button type="submit" class="btn-primary w-full">Takıma katıl</button>
            </form>
        @endif
    </section>
</x-layouts.app>
