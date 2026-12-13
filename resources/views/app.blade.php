<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="theme-color" content="#26463B" />
        @if (! empty($seo['description']))
            <meta name="description" content="{{ $seo['description'] }}" />
        @endif
        @if (! empty($seo['keywords']))
            <meta name="keywords" content="{{ $seo['keywords'] }}" />
        @endif
        @if (! empty($seo['robots']))
            <meta name="robots" content="{{ $seo['robots'] }}" />
        @endif
        @if (! empty($seo['canonical']))
            <link rel="canonical" href="{{ $seo['canonical'] }}" />
        @endif

        <meta property="og:type" content="{{ $seo['og_type'] ?? 'website' }}" />
        <meta property="og:locale" content="{{ $seo['locale'] ?? 'id_ID' }}" />
        <meta property="og:site_name" content="{{ $seo['site_name'] ?? config('app.name', 'Keluh Kesah') }}" />
        @if (! empty($seo['canonical']))
            <meta property="og:url" content="{{ $seo['canonical'] }}" />
        @endif
        <meta property="og:title" content="{{ $seo['title'] ?? config('app.name', 'Keluh Kesah') }}" />
        @if (! empty($seo['description']))
            <meta property="og:description" content="{{ $seo['description'] }}" />
        @endif
        @if (! empty($seo['og_image']))
            <meta property="og:image" content="{{ $seo['og_image'] }}" />
            <meta property="og:image:width" content="{{ $seo['og_image_width'] ?? 1200 }}" />
            <meta property="og:image:height" content="{{ $seo['og_image_height'] ?? 630 }}" />
            <meta property="og:image:alt" content="{{ $seo['og_image_alt'] ?? ($seo['site_name'] ?? config('app.name', 'Keluh Kesah')) }}" />
        @endif

        <meta name="twitter:card" content="summary_large_image" />
        <meta name="twitter:title" content="{{ $seo['title'] ?? config('app.name', 'Keluh Kesah') }}" />
        @if (! empty($seo['description']))
            <meta name="twitter:description" content="{{ $seo['description'] }}" />
        @endif
        @if (! empty($seo['og_image']))
            <meta name="twitter:image" content="{{ $seo['og_image'] }}" />
        @endif

        <link rel="icon" type="image/svg+xml" href="/favicon.svg?v=3" />
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png?v=2" />
        <link rel="icon" href="/favicon.ico?v=2" sizes="any" />
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png?v=2" />
        <link rel="alternate" type="text/plain" href="{{ route('seo.llms') }}" title="LLMs.txt" />
        <title inertia>{{ $seo['title'] ?? config('app.name', 'Keluh Kesah') }}</title>
        @foreach (($seo['json_ld'] ?? []) as $schema)
            <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @endforeach
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="bg-[#FAFAF8] text-stone-900 antialiased selection:bg-emerald-100 selection:text-emerald-900">
        @inertia
        @includeIf('partials.ssr-public-content', ['seo' => $seo ?? []])
    </body>
</html>
