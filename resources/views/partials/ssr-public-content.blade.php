@php
    $ssr = $seo['ssr_page'] ?? null;
@endphp

@if (is_array($ssr))
    <div id="ssr-content" class="min-h-screen bg-[#FAFAF8] text-stone-900">
        <header class="border-b border-stone-200/80 bg-[#FAFAF8]">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4 sm:px-6">
                <a href="{{ route('home') }}" class="text-lg font-bold tracking-tight text-[#26463B]">
                    {{ $ssr['brand_name'] }}
                </a>
                <nav aria-label="Navigasi utama" class="flex flex-wrap items-center gap-4 text-sm text-stone-700">
                    <a href="{{ route('public.review.demo') }}" class="hover:text-[#26463B]">Demo Ulasan</a>
                    <a href="{{ route('login') }}" class="hover:text-[#26463B]">Masuk</a>
                    <a href="{{ route('register') }}" class="rounded-full bg-[#26463B] px-4 py-2 font-medium text-white">Mulai Sekarang</a>
                </nav>
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-16">
            <section class="max-w-3xl">
                @if (! empty($ssr['badge']))
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#26463B]">{{ $ssr['badge'] }}</p>
                @endif
                <h1 class="mt-3 text-3xl font-bold tracking-tight text-stone-900 sm:text-5xl">
                    {{ $ssr['heading'] }}
                </h1>
                @if (! empty($ssr['description']))
                    <p class="mt-4 text-base leading-relaxed text-stone-600 sm:text-lg">
                        {{ $ssr['description'] }}
                    </p>
                @endif
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="{{ route('register') }}" class="rounded-full bg-[#26463B] px-6 py-3 text-sm font-semibold text-white">Buat QR Ulasan Sekarang</a>
                    <a href="{{ route('public.review.demo') }}" class="rounded-full border border-stone-300 px-6 py-3 text-sm font-semibold text-stone-800">Coba Demo Interaktif</a>
                </div>
            </section>

            @if (($ssr['route'] ?? '') === 'home')
                <section class="mt-14 border-t border-stone-200 pt-10">
                    <h2 class="text-2xl font-bold text-stone-900">Cara Kerja {{ $ssr['brand_name'] }}</h2>
                    <ol class="mt-6 grid gap-6 sm:grid-cols-3">
                        <li class="rounded-2xl border border-stone-200 bg-white p-6">
                            <h3 class="font-semibold text-stone-900">1. Tempel Link Google Maps</h3>
                            <p class="mt-2 text-sm text-stone-600">Masukkan tautan Google Maps usaha Anda dan sistem otomatis mendeteksi Google Place ID tanpa pengaturan teknis rumit.</p>
                        </li>
                        <li class="rounded-2xl border border-stone-200 bg-white p-6">
                            <h3 class="font-semibold text-stone-900">2. Pilih PDF Siap Cetak atau Stand Akrilik + NFC</h3>
                            <p class="mt-2 text-sm text-stone-600">Unduh file QR siap cetak untuk meja kasir atau pesan Stand Akrilik + Chip NFC yang langsung dikirim ke lokasi usaha Anda.</p>
                        </li>
                        <li class="rounded-2xl border border-stone-200 bg-white p-6">
                            <h3 class="font-semibold text-stone-900">3. Rating Tinggi ke Google, Masukan Privat ke Dashboard</h3>
                            <p class="mt-2 text-sm text-stone-600">Pelanggan yang puas (4–5 bintang) langsung diarahkan ke Google Business Review, sedangkan masukan 1–3 bintang tersimpan aman di dashboard pemilik usaha.</p>
                        </li>
                    </ol>
                </section>

                @if (! empty($ssr['plans']))
                    <section class="mt-14 border-t border-stone-200 pt-10">
                        <h2 class="text-2xl font-bold text-stone-900">{{ $ssr['pricing_title'] }}</h2>
                        @if (! empty($ssr['pricing_subtitle']))
                            <p class="mt-2 text-sm text-stone-600">{{ $ssr['pricing_subtitle'] }}</p>
                        @endif
                        <div class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($ssr['plans'] as $plan)
                                <article class="rounded-2xl border border-stone-200 bg-white p-6">
                                    @if (! empty($plan['badge']))
                                        <p class="text-xs font-semibold uppercase tracking-wide text-[#26463B]">{{ $plan['badge'] }}</p>
                                    @endif
                                    <h3 class="mt-2 text-lg font-bold text-stone-900">{{ $plan['name'] }}</h3>
                                    <p class="mt-2 text-2xl font-bold text-[#26463B]">
                                        Rp{{ number_format((int) ($plan['price'] ?? 0), 0, ',', '.') }}
                                    </p>
                                    @if (! empty($plan['description']))
                                        <p class="mt-3 text-sm text-stone-600">{{ $plan['description'] }}</p>
                                    @endif
                                    @if (! empty($plan['features']) && is_array($plan['features']))
                                        <ul class="mt-4 space-y-2 text-sm text-stone-700">
                                            @foreach ($plan['features'] as $feature)
                                                <li>{{ $feature }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if (! empty($ssr['faqs']))
                    <section class="mt-14 border-t border-stone-200 pt-10">
                        <h2 class="text-2xl font-bold text-stone-900">Pertanyaan Umum</h2>
                        <dl class="mt-6 space-y-4">
                            @foreach ($ssr['faqs'] as $faq)
                                <div class="rounded-2xl border border-stone-200 bg-white p-5">
                                    <dt class="font-semibold text-stone-900">{{ $faq['question'] }}</dt>
                                    <dd class="mt-2 text-sm leading-relaxed text-stone-600">{{ $faq['answer'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endif
            @endif
        </main>

        <footer class="border-t border-stone-200 bg-[#F2EBE0]/50">
            <div class="mx-auto max-w-6xl px-4 py-8 text-sm text-stone-600 sm:px-6">
                <p class="font-semibold text-stone-900">{{ $ssr['footer_tagline'] }}</p>
                @if (! empty($ssr['contact_email']))
                    <p class="mt-1">Email: {{ $ssr['contact_email'] }}</p>
                @endif
                @if (! empty($ssr['contact_address']))
                    <p class="mt-1">{{ $ssr['contact_address'] }}</p>
                @endif
                <nav aria-label="Tautan kebijakan" class="mt-4 flex flex-wrap gap-4">
                    <a href="{{ route('legal.terms') }}">Syarat &amp; Ketentuan</a>
                    <a href="{{ route('legal.privacy') }}">Kebijakan Privasi</a>
                    <a href="{{ route('legal.refund') }}">Kebijakan Pengembalian</a>
                    <a href="{{ route('seo.sitemap') }}">Sitemap</a>
                </nav>
            </div>
        </footer>
    </div>
@endif
