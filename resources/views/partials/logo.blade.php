<a href="{{ auth()->check() ? route('dashboard') : route('home') }}" class="group flex items-center gap-2 rounded-full focus-visible:outline-2 focus-visible:outline-aurora-cyan">
    <img src="{{ asset('images/logo-mark.png') }}" alt="NewsBird" class="h-8 w-auto" width="160" height="129">
    <span aria-hidden="true" class="text-[17px] font-bold tracking-tight text-white">news<span class="text-cyan-300">bird</span></span>
</a>
