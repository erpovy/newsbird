@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title ? $title.' · Yönetim' : 'Yönetim'])
</head>
<body>
    @include('partials.aurora')
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 btn-primary">İçeriğe geç</a>

    <header class="sticky top-0 z-40 px-3 pt-3 sm:px-6 sm:pt-5">
        <nav aria-label="Yönetim menüsü" class="glass-strong mx-auto flex max-w-6xl flex-wrap items-center gap-2 !rounded-[1.6rem] px-3 py-2.5 sm:px-4">
            @include('partials.logo')
            <span class="chip">Yönetim</span>

            <div class="order-3 -mx-1 flex w-full gap-1 overflow-x-auto px-1 pt-1 sm:order-none sm:ml-6 sm:w-auto sm:pt-0">
                @foreach ([['admin.overview', 'Genel bakış'], ['admin.users', 'Kullanıcılar'], ['admin.plans', 'Fiyatlar'], ['admin.sources', 'Kaynaklar'], ['admin.bank-transfers', 'Havaleler'], ['admin.settings', 'Ayarlar']] as [$route, $label])
                    <a href="{{ route($route.'.index') }}" class="nav-link" @if (request()->routeIs($route.'.*')) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                @can('super-admin')
                    <a href="{{ route('admin.activity.index') }}" class="nav-link" @if (request()->routeIs('admin.activity.*')) aria-current="page" @endif>Aktivite</a>
                @endcan
            </div>

            <div class="ml-auto flex items-center gap-2">
                <a href="{{ route('dashboard') }}" class="btn-glass btn-sm">Uygulamaya dön</a>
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
