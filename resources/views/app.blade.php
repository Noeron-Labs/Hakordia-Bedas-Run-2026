<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="HAKORDIA BEDAS RUN 2026. Satu langkah, satu integritas. 12 Desember 2026 di Dome Bale Rame, Kabupaten Bandung.">
    @if (($page['component'] ?? null) !== 'Home')
        <meta name="csrf-token" content="{{ csrf_token() }}">
    @endif
    <link rel="icon" type="image/webp" href="/assets/logo-stacked.webp">
    @if (($page['component'] ?? null) === 'Home')
        <link rel="preload" as="image" href="/assets/logo.webp" fetchpriority="high">
        <link rel="preload" as="image" href="/assets/hero-poster.webp" fetchpriority="high">
    @endif
    @viteReactRefresh
    @vite(['resources/js/app.tsx'])
    @inertiaHead
</head>
<body>
    @inertia
    @if (($page['component'] ?? null) === 'Home')
        @include('partials.landing-preloader')
    @endif
</body>
</html>
