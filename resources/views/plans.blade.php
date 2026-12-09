<x-layouts.app title="Planlar">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Planınızı <span class="font-display font-normal italic text-gradient">seçin</span></h1>
    <p class="mt-2 text-sm text-white/55">
        Şu an <strong class="text-white">{{ $currentPlan->name }}</strong> planındasınız · {{ $trackerCount }} / {{ $currentPlan->max_trackers }} görev kullanılıyor.
    </p>

    @if (auth()->user()->isTeamGuest())
        <p class="glass mt-6 !rounded-3xl px-5 py-4 text-sm text-white/75">
            <strong class="text-white">{{ auth()->user()->team->name }}</strong> takımındasınız; planı takım sahibi
            ({{ auth()->user()->team->owner->name }}) yönetir.
        </p>
    @endif

    @if ($latestSubscription)
        <section class="glass mt-6 flex flex-wrap items-center gap-4 !rounded-3xl px-5 py-4" aria-label="Abonelik durumu">
            <div class="min-w-0 flex-1 text-sm">
                <p class="font-semibold text-white">{{ $latestSubscription->plan->name }} aboneliği · {{ $latestSubscription->status->label() }}</p>
                <p class="mt-0.5 text-white/55">
                    @switch($latestSubscription->status)
                        @case(\App\Enums\SubscriptionStatus::Active)
                            @if ($latestSubscription->payment_method === \App\Enums\PaymentMethod::BankTransfer)
                                Havale ile ödendi; planınız {{ $latestSubscription->current_period_end?->format('d.m.Y') }} tarihine kadar açık. Süre dolmadan yeniden havale yaparak uzatabilirsiniz.
                                @break
                            @endif
                            Sonraki ödeme yaklaşık {{ $latestSubscription->current_period_end?->subDay()->format('d.m.Y') }} tarihinde kartınızdan otomatik çekilecek.
                            @break
                        @case(\App\Enums\SubscriptionStatus::Canceled)
                            Özellikler {{ $latestSubscription->current_period_end?->format('d.m.Y') }} tarihine kadar açık kalacak.
                            @break
                        @case(\App\Enums\SubscriptionStatus::Unpaid)
                            Son ödeme alınamadı. Yeniden abone olarak planınızı geri açabilirsiniz.
                            @break
                        @default
                            Abonelik sona erdi.
                    @endswitch
                </p>
            </div>
            @if ($activeSubscription)
                <form method="POST" action="{{ route('billing.cancel') }}" onsubmit="return confirm('Abonelik iptal edilsin mi? Ödenmiş dönemin sonuna kadar özellikler açık kalır.')">
                    @csrf
                    <button type="submit" class="btn-danger btn-sm">Aboneliği iptal et</button>
                </form>
            @endif
        </section>
    @endif

    @if ($pendingBankOrder)
        <section class="glass-strong mt-6 !rounded-3xl p-5 sm:p-6" aria-labelledby="bank-order-heading">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 id="bank-order-heading" class="font-semibold text-white">Havale bekleniyor · {{ $pendingBankOrder->plan->name }}, {{ $pendingBankOrder->months }} ay</h2>
                    <p class="mt-1 text-sm text-white/55">Havaleyi {{ $pendingBankOrder->created_at->addDays(\App\Services\PaymentMethods::BANK_ORDER_VALID_DAYS)->format('d.m.Y') }} tarihine kadar yapın; ödenmeyen sipariş bu tarihte kapanır. Ödemeniz onaylanınca planınız açılır.</p>
                </div>
                <form method="POST" action="{{ route('billing.bank-transfer.destroy', $pendingBankOrder) }}" onsubmit="return confirm('Havale siparişi iptal edilsin mi?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn-glass btn-sm">Siparişi iptal et</button>
                </form>
            </div>
            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                @foreach ([
                    ['Tutar', number_format($pendingBankOrder->amount / 100, 0, ',', '.').' ₺'],
                    ['Açıklamaya yazın', $pendingBankOrder->bank_reference],
                    ['Banka', $bank['name']],
                    ['Hesap sahibi', $bank['holder']],
                ] as [$label, $value])
                    <div>
                        <dt class="text-xs tracking-wide text-white/50 uppercase">{{ $label }}</dt>
                        <dd class="mt-1 font-semibold text-white">{{ $value }}</dd>
                    </div>
                @endforeach
                <div class="sm:col-span-2">
                    <dt class="text-xs tracking-wide text-white/50 uppercase">IBAN</dt>
                    <dd class="mt-1 font-mono text-base font-semibold text-white select-all">{{ \App\Services\PaymentMethods::formatIban($bank['iban']) }}</dd>
                </div>
            </dl>
            @if ($bank['note'])
                <p class="mt-4 text-sm text-white/65">{{ $bank['note'] }}</p>
            @endif
        </section>
    @endif

    <div class="mt-10 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
        @foreach ($plans as $plan)
            @include('partials.plan-card', [
                'featured' => $plan->slug === 'pro',
                'cta' => new \Illuminate\Support\HtmlString(view('partials.plan-cta', [
                    'plan' => $plan,
                    'isCurrent' => $plan->id === $currentPlan->id,
                    'activeSubscription' => $activeSubscription,
                    'iyzicoEnabled' => $iyzicoEnabled,
                    'bankTransferEnabled' => $bankTransferEnabled,
                    'bankMonths' => $bankMonths,
                ])->render()),
            ])
        @endforeach
    </div>
    <p class="mt-6 text-center text-xs text-white/45">
        @if ($iyzicoEnabled)Kartla ödemeler iyzico ile alınır ve her ay otomatik yenilenir; istediğiniz zaman iptal edebilirsiniz.@endif
        @if ($bankTransferEnabled)Banka havalesiyle 1, 3 veya 12 aylık ön ödeme yapabilirsiniz.@endif
    </p>

    @if ($payments->isNotEmpty())
        <section class="glass mt-10 overflow-x-auto p-2" aria-labelledby="payments-heading">
            <h2 id="payments-heading" class="px-4 pt-3 text-lg font-semibold text-white">Ödeme geçmişi</h2>
            <table class="mt-2 w-full text-left text-sm">
                <thead class="text-[11px] tracking-wide text-white/50 uppercase">
                    <tr><th class="px-4 py-3">Tarih</th><th class="px-4 py-3">Plan</th><th class="px-4 py-3">Tutar</th><th class="px-4 py-3">Durum</th></tr>
                </thead>
                <tbody class="divide-y divide-white/[0.06]">
                    @foreach ($payments as $payment)
                        <tr>
                            <td class="px-4 py-3 text-white/70">{{ $payment->created_at->format('d.m.Y') }}</td>
                            <td class="px-4 py-3 font-medium text-white">{{ $payment->plan_name }}</td>
                            <td class="px-4 py-3 text-white/70">{{ $payment->formattedAmount() }}</td>
                            <td class="px-4 py-3">
                                <span @class(['chip', 'chip-live' => $payment->status === \App\Enums\PaymentStatus::Paid, 'chip-paused' => $payment->status !== \App\Enums\PaymentStatus::Paid])>{{ $payment->status->label() }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="px-4 pt-2 pb-3 text-xs text-white/45">Bu liste ödeme kayıtlarınızı gösterir; resmi fatura yerine geçmez.</p>
        </section>
    @endif
</x-layouts.app>
