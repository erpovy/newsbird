{{-- Expects: $plan, optional $isCurrent, $featured, $cta (html) --}}
<article @class(['relative flex flex-col p-7', 'glass-strong ring-1 ring-cyan-300/30' => $featured ?? false, 'glass' => ! ($featured ?? false)])>
    @if ($featured ?? false)
        <span class="chip absolute -top-3 left-7 !bg-cyan-300/20 !text-cyan-100">En popüler</span>
    @endif
    <h3 class="text-lg font-semibold text-white">{{ $plan->name }}</h3>
    <p class="mt-4 flex items-baseline gap-1">
        <span class="text-4xl font-semibold tracking-tight text-white">{{ $plan->formattedPrice() }}</span>
        @if ($plan->price_monthly > 0)<span class="text-sm text-white/50">/ ay</span>@endif
    </p>
    <ul class="mt-6 space-y-3 text-sm text-white/75">
        <li class="flex gap-2"><span class="text-cyan-300" aria-hidden="true">✦</span>{{ $plan->max_trackers }} arama görevi</li>
        <li class="flex gap-2"><span class="text-cyan-300" aria-hidden="true">✦</span>{{ $plan->min_interval_hours }} saatte bire kadar tarama</li>
        @if ($plan->max_members > 1)<li class="flex gap-2"><span class="text-cyan-300" aria-hidden="true">✦</span>{{ $plan->max_members }} kişilik takım</li>@endif
        @if ($plan->allowsArchiveSearch())<li class="flex gap-2"><span class="text-cyan-300" aria-hidden="true">✦</span>Geçmiş tarihli haber araması</li>@endif
        @foreach ($plan->features ?? [] as $feature)
            <li class="flex gap-2"><span class="text-cyan-300" aria-hidden="true">✦</span>{{ $feature }}</li>
        @endforeach
    </ul>
    <div class="mt-auto pt-7">{{ $cta }}</div>
</article>
