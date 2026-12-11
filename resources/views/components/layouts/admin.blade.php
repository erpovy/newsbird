@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title ? $title.' · Yönetim' : 'Yönetim'])
</head>
<body>
    @include('partials.aurora')
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 btn-primary">İçeriğe geç</a>

    @php
        $adminLinks = collect([
            'admin.overview' => 'Genel bakış', 'admin.users' => 'Kullanıcılar', 'admin.plans' => 'Fiyatlar',
            'admin.sources' => 'Kaynaklar', 'admin.bank-transfers' => 'Havaleler', 'admin.settings' => 'Ayarlar',
        ])->when(auth()->user()->can('super-admin'), fn ($links) => $links->put('admin.activity', 'Aktivite'));
        $currentLabel = $adminLinks->first(fn ($label, $route) => request()->routeIs($route.'.*')) ?? 'Menü';
    @endphp

    <header class="sticky top-0 z-40 px-3 pt-3 sm:px-6 sm:pt-5">
        <nav aria-label="Yönetim menüsü" class="glass-strong relative mx-auto flex max-w-6xl items-center gap-2 max-sm:[&>a:first-child>span]:hidden [&>a:first-child]:shrink-0 !rounded-[1.6rem] px-3 py-2.5 sm:px-4">
            @include('partials.logo')
            <span class="chip hidden shrink-0 sm:inline-flex">Yönetim</span>

            {{-- Phones and tablets: one row with a dropdown, so the sticky header stays short and every page is reachable. --}}
            <details class="group lg:hidden">
                <summary class="nav-link flex cursor-pointer list-none items-center gap-1 whitespace-nowrap !bg-white/12 !px-3 !text-white [&::-webkit-details-marker]:hidden">
                    {{ $currentLabel }}
                    <svg class="size-3.5 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.2 7.2a.75.75 0 0 1 1.06 0L10 10.94l3.74-3.74a.75.75 0 1 1 1.06 1.06l-4.27 4.27a.75.75 0 0 1-1.06 0L5.2 8.26a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
                </summary>
                <div class="absolute inset-x-0 top-full mt-2 grid grid-cols-2 gap-1 sm:grid-cols-4 rounded-3xl border border-white/12 bg-[rgb(12_15_28/0.97)] p-2 shadow-2xl shadow-black/60">
                    @foreach ($adminLinks as $route => $label)
                        <a href="{{ route($route.'.index') }}" class="nav-link whitespace-nowrap" @if (request()->routeIs($route.'.*')) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </div>
            </details>

            <div class="hidden min-w-0 gap-1 lg:ml-4 lg:flex">
                @foreach ($adminLinks as $route => $label)
                    <a href="{{ route($route.'.index') }}" class="nav-link whitespace-nowrap" @if (request()->routeIs($route.'.*')) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </div>

            <div class="ml-auto flex shrink-0 items-center gap-2">
                <a href="{{ route('dashboard') }}" class="btn-glass btn-sm" aria-label="Uygulamaya dön"><span class="sm:hidden" aria-hidden="true">←</span><span class="hidden sm:inline">Uygulamaya dön</span></a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn-glass btn-sm">Çıkış</button>
                </form>
            </div>
        </nav>
    </header>

    <main id="main" class="mx-auto max-w-6xl px-4 pt-8 pb-20 sm:px-6 sm:pt-10">
        @include('partials.flash')
        {{ $slot }}
    </main>
</body>
</html>
