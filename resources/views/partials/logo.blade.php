<a href="{{ auth()->check() ? route('dashboard') : route('home') }}" class="group flex items-center gap-2.5 rounded-full focus-visible:outline-2 focus-visible:outline-aurora-cyan">
    <span class="glass-strong grid size-9 place-items-center !rounded-2xl">
        <svg viewBox="0 0 24 24" class="size-5" fill="none" aria-hidden="true">
            <path d="M3 13c3.5-1 6-3.8 7-8 1.6 3.2 4.4 5 8.5 5.2L21 9l-1.4 3.1C18 16.4 14.2 19 9.6 19H5l2.4-2.6C5.4 16 3.9 14.8 3 13Z" fill="url(#nb-g)"/>
            <circle cx="15.5" cy="11" r="1" fill="#060914"/>
            <defs><linearGradient id="nb-g" x1="3" y1="5" x2="21" y2="19" gradientUnits="userSpaceOnUse"><stop stop-color="#fff"/><stop offset=".55" stop-color="#c4b5fd"/><stop offset="1" stop-color="#67e8f9"/></linearGradient></defs>
        </svg>
    </span>
    <span class="text-[15px] font-semibold tracking-tight text-white">News<span class="font-display text-lg font-normal italic text-white/80">bird</span></span>
</a>
