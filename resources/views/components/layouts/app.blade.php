@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body>
    @include('partials.aurora', ['dim' => true])
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 btn-primary">İçeriğe geç</a>

    <header class="sticky top-0 z-40 px-3 pt-3 sm:px-6 sm:pt-5">
        <nav aria-label="Ana menü" class="glass-strong mx-auto flex max-w-6xl flex-wrap items-center gap-2 !rounded-[1.6rem] px-3 py-2.5 sm:px-4">
            @include('partials.logo')

            <div class="order-3 -mx-1 flex w-full gap-1 overflow-x-auto px-1 pt-1 sm:order-none sm:ml-6 sm:w-auto sm:pt-0">
                @php
                    $links = [
                        ['dashboard', 'Panel'],
                        ['articles.index', 'Geçmiş'],
                        ['plans.index', 'Planlar'],
                        ['settings', 'Ayarlar'],
                    ];
                @endphp
                @foreach ($links as [$route, $label])
                    <a href="{{ route($route) }}" class="nav-link" @if (request()->routeIs($route, $route === 'dashboard' ? 'trackers.*' : '')) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                @can('admin')
                    <a href="{{ route('admin.sources.index') }}" class="nav-link" @if (request()->routeIs('admin.sources.*')) aria-current="page" @endif>Kaynaklar</a>
                    <a href="{{ route('admin.plans.index') }}" class="nav-link" @if (request()->routeIs('admin.plans.*')) aria-current="page" @endif>Fiyatlar</a>
                    <a href="{{ route('admin.users.index') }}" class="nav-link" @if (request()->routeIs('admin.users.*')) aria-current="page" @endif>Müşteriler</a>
                @endcan
            </div>

            <div class="ml-auto flex items-center gap-2">
                <span class="hidden text-right leading-tight md:block">
                    <span class="block text-xs font-semibold text-white">{{ auth()->user()->name }}</span>
                    <span class="block text-[11px] text-white/50">{{ auth()->user()->currentPlan()->name }} plan</span>
                </span>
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
