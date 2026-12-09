{{-- Expects: $plan, $isCurrent, $activeSubscription, $iyzicoEnabled, $bankTransferEnabled, $bankMonths --}}
@php
    $isPaidPlan = ! $plan->is_default && $plan->price_monthly > 0;
    $canBuy = $isPaidPlan && ! auth()->user()->isTeamGuest();
    $offersCard = $canBuy && ! $isCurrent && $iyzicoEnabled && $plan->isPurchasable();
    // Prepaid customers renew the current plan the same way they bought it.
    $offersBank = $canBuy && $bankTransferEnabled && $activeSubscription === null;
@endphp

<div class="space-y-2">
    @if ($isCurrent)
        <span class="btn-glass w-full opacity-70">Mevcut planınız</span>
    @endif

    @if ($offersCard && $activeSubscription !== null)
        <form method="POST" action="{{ route('billing.upgrade', $plan) }}" onsubmit="return confirm('{{ $plan->name }} planına geçilsin mi? Yeni ücret hemen geçerli olur.')">
            @csrf
            <button type="submit" class="btn-primary w-full">{{ $plan->name }} plana geç</button>
        </form>
    @elseif ($offersCard)
        <a href="{{ route('billing.checkout', $plan) }}" class="btn-primary w-full">Kartla abone ol</a>
    @endif

    @if ($offersBank)
        <form method="POST" action="{{ route('billing.bank-transfer.store', $plan) }}" class="flex gap-2">
            @csrf
            <label for="months-{{ $plan->id }}" class="sr-only">{{ $plan->name }} için süre</label>
            <select id="months-{{ $plan->id }}" name="months" class="input !w-auto !py-2 text-xs">
                @foreach ($bankMonths as $months)
                    <option value="{{ $months }}">{{ $months }} ay · {{ number_format($plan->price_monthly * $months / 100, 0, ',', '.') }} ₺</option>
                @endforeach
            </select>
            <button type="submit" class="btn-glass flex-1 !px-3 text-xs">{{ $isCurrent ? 'Havale ile uzat' : 'Havale ile öde' }}</button>
        </form>
    @endif
</div>
