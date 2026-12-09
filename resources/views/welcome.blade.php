<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => 'Önemli haberleri kaçırmayın'])
    <meta name="description" content="NewsBird, belirlediğiniz kelime ve cümleleri güvenilir haber kaynaklarında 1, 3, 6 veya 12 saatte bir tarar; yeni haber çıktığında size e-posta gönderir.">
</head>
<body>
    @include('partials.aurora')

    <header class="px-3 pt-3 sm:px-6 sm:pt-5">
        <nav aria-label="Ana menü" class="glass-strong mx-auto flex max-w-6xl items-center gap-2 !rounded-[1.6rem] px-3 py-2.5 sm:px-4">
            @include('partials.logo')
            <div class="ml-auto flex items-center gap-1 sm:gap-2">
                <a href="#nasil" class="nav-link hidden sm:inline-flex">Nasıl çalışır</a>
                <a href="#fiyatlar" class="nav-link hidden sm:inline-flex">Fiyatlar</a>
                @auth
                    <a href="{{ route('dashboard') }}" class="btn-primary btn-sm">Panele git</a>
                @else
                    <a href="{{ route('login') }}" class="nav-link">Giriş</a>
                    <a href="{{ route('register') }}" class="btn-primary btn-sm">Ücretsiz başla</a>
                @endauth
            </div>
        </nav>
    </header>

    <main>
        @if (session('status'))
            <div class="mx-auto max-w-6xl px-4 pt-6 sm:px-6">@include('partials.flash')</div>
        @endif

        {{-- Hero --}}
        <section class="mx-auto grid max-w-6xl items-center gap-12 px-4 pt-16 pb-20 sm:px-6 lg:grid-cols-[1.1fr_1fr] lg:pt-24" aria-labelledby="hero-heading">
            <div>
                <span class="chip"><span class="dot-live" aria-hidden="true"></span>Güvenilir kaynaklar, sürekli taranıyor</span>
                <h1 id="hero-heading" class="mt-6 text-5xl leading-[1.02] font-semibold tracking-tight text-white sm:text-6xl lg:text-7xl">
                    Haberi siz aramayın,<br>
                    <span class="font-display font-normal italic text-gradient">haber sizi bulsun.</span>
                </h1>
                <p class="mt-6 max-w-xl text-lg leading-relaxed text-white/65">
                    Takip etmek istediğiniz kelime veya cümleyi yazın. NewsBird güvenilir kaynakları 1, 3, 6 veya 12 saatte bir tarar,
                    yeni bir haber çıktığında bağlantısıyla birlikte e-postanıza gönderir ve arşivinize kaydeder.
                </p>
                <div class="mt-9 flex flex-wrap gap-3">
                    <a href="{{ route('register') }}" class="btn-primary !px-7 !py-3.5 !text-base">Ücretsiz hesap oluştur</a>
                    <a href="#nasil" class="btn-glass !px-7 !py-3.5 !text-base">Nasıl çalışır?</a>
                </div>
                <p class="mt-4 text-xs text-white/45">Kredi kartı gerekmez · Ücretsiz planda 2 arama görevi</p>
            </div>

            {{-- Illustrative product preview --}}
            <div class="relative" aria-hidden="true">
                <div class="absolute -inset-6 rounded-[2.5rem] bg-gradient-to-tr from-violet-500/20 via-transparent to-cyan-400/20 blur-2xl"></div>
                <div class="glass-strong relative rotate-1 p-5 sm:p-6">
                    <div class="flex items-center gap-3">
                        <span class="font-semibold text-white">“yenilenebilir enerji yatırımı”</span>
                        <span class="chip chip-live ml-auto"><span class="dot-live"></span>3 sa</span>
                    </div>
                    <div class="glass-inset mt-5 divide-y divide-white/[0.06]">
                        @foreach ([['AA', 'Anadolu Ajansı', 'Rüzgar enerjisine yeni yatırım teşvikleri açıklandı', '12 dk önce'], ['BB', 'BBC', 'Güneş paneli kurulumlarında rekor yıl beklentisi', '48 dk önce'], ['DW', 'DW', 'Avrupa\'dan yenilenebilir enerji fonuna ek kaynak', '2 sa önce']] as [$initials, $source, $headline, $ago])
                            <div class="flex items-start gap-3 px-4 py-3.5">
                                <span class="grid size-8 shrink-0 place-items-center rounded-xl bg-white/[0.08] text-[11px] font-bold text-white/70 ring-1 ring-white/10">{{ $initials }}</span>
                                <span class="min-w-0">
                                    <span class="block text-sm leading-snug font-medium text-white">{{ $headline }}</span>
                                    <span class="mt-1 block text-xs text-white/50">{{ $source }} · {{ $ago }}</span>
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="glass absolute -bottom-8 -left-4 flex -rotate-2 items-center gap-3 !rounded-2xl px-4 py-3 sm:-left-10">
                    <span class="grid size-9 place-items-center rounded-xl bg-gradient-to-br from-violet-400 to-cyan-300 text-ink">✉</span>
                    <span class="text-xs leading-tight">
                        <span class="block font-semibold text-white">3 yeni haber bulundu</span>
                        <span class="text-white/55">E-postanıza gönderildi</span>
                    </span>
                </div>
            </div>
        </section>

        {{-- How it works --}}
        <section id="nasil" class="mx-auto max-w-6xl scroll-mt-24 px-4 py-16 sm:px-6" aria-labelledby="how-heading">
            <h2 id="how-heading" class="text-3xl font-semibold tracking-tight text-white sm:text-4xl">
                Üç adımda <span class="font-display font-normal italic text-gradient">kişisel haber radarı</span>
            </h2>
            <div class="mt-10 grid gap-5 md:grid-cols-6">
                <article class="glass p-7 md:col-span-4">
                    <span class="font-display text-5xl text-white/30 italic">01</span>
                    <h3 class="mt-4 text-xl font-semibold text-white">Ne takip edeceğinizi yazın</h3>
                    <p class="mt-2 max-w-md text-white/60">Bir şirket adı, bir yasa tasarısı, bir rakip ya da tam bir cümle. Tırnak içinde yazdığınız ifadeler birebir aranır.</p>
                </article>
                <article class="glass p-7 md:col-span-2">
                    <span class="font-display text-5xl text-white/30 italic">02</span>
                    <h3 class="mt-4 text-xl font-semibold text-white">Sıklığı seçin</h3>
                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ([1, 3, 6, 12] as $hours)<span class="chip">{{ $hours }} saat</span>@endforeach
                    </div>
                </article>
                <article class="glass p-7 md:col-span-3">
                    <span class="font-display text-5xl text-white/30 italic">03</span>
                    <h3 class="mt-4 text-xl font-semibold text-white">Haber gelince haberiniz olsun</h3>
                    <p class="mt-2 text-white/60">Yeni haber bulunduğunda başlık ve bağlantıları e-postanıza gelir. Aynı haber size ikinci kez gönderilmez.</p>
                </article>
                <article class="glass p-7 md:col-span-3">
                    <span class="text-3xl" aria-hidden="true">🛡️</span>
                    <h3 class="mt-4 text-xl font-semibold text-white">Yalnızca güvenilir kaynaklar</h3>
                    <p class="mt-2 text-white/60">Anadolu Ajansı, BBC, DW, Reuters, AP ve diğerleri. Editörlerimizin onayladığı kaynak listesi dışındaki siteler sonuçlara girmez.</p>
                </article>
            </div>
        </section>

        {{-- Pricing --}}
        <section id="fiyatlar" class="mx-auto max-w-6xl scroll-mt-24 px-4 py-16 sm:px-6" aria-labelledby="pricing-heading">
            <h2 id="pricing-heading" class="text-center text-3xl font-semibold tracking-tight text-white sm:text-4xl">
                İhtiyacınıza göre <span class="font-display font-normal italic text-gradient">ölçeklenin</span>
            </h2>
            <div class="mt-12 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                @foreach ($plans as $plan)
                    @include('partials.plan-card', [
                        'featured' => $plan->slug === 'pro',
                        'cta' => new \Illuminate\Support\HtmlString('<a href="'.route('register').'" class="'.($plan->slug === 'pro' ? 'btn-primary' : 'btn-glass').' w-full">Başla</a>'),
                    ])
                @endforeach
            </div>
        </section>
    </main>

    <footer class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 border-t border-white/10 px-4 py-10 text-sm text-white/45 sm:flex-row sm:px-6">
        @include('partials.logo')
        <nav aria-label="Yasal" class="flex gap-4">
            <a href="{{ route('legal.privacy') }}" class="hover:text-white">KVKK ve Gizlilik</a>
            <a href="{{ route('legal.terms') }}" class="hover:text-white">Kullanım Şartları</a>
        </nav>
        <p>© {{ date('Y') }} {{ config('app.name') }}. Tüm hakları saklıdır.</p>
    </footer>
</body>
</html>
