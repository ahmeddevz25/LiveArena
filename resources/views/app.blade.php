<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <meta name="theme-color" content="#0b0f1a">
    @php
        $bootProfile = $initialHome['profile'] ?? null;
        $bootTournaments = $initialHome['tournaments'] ?? null;
        $pageTitle = ($bootProfile?->brand_name ?: 'CHIZQUEADO').' — '.($bootProfile?->brand_subtitle ?: 'Esports Tournaments');
        $avatarPreload = $bootProfile?->avatar_url ?: '/images/creator-dp.png';
        $firstBannerPreload = null;
        if ($bootTournaments) {
            foreach ($bootTournaments as $bt) {
                if ($bt->status !== 'final' && $bt->banner_url) {
                    $firstBannerPreload = $bt->banner_url;
                    break;
                }
            }
        }
    @endphp
    <title>{{ $pageTitle }}</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="icon" type="image/png" sizes="64x64" href="/favicon.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" onload="this.onload=null;this.rel='stylesheet'">
    <noscript>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    </noscript>
    @if(!empty($initialHome['tournaments']))
        <link rel="preload" as="image" href="{{ $avatarPreload }}" fetchpriority="high">
        @if($firstBannerPreload)
            <link rel="preload" as="image" href="{{ $firstBannerPreload }}" fetchpriority="high">
        @endif
    @endif
    @if(!empty($initialHome))
        <script>window.__INITIAL_HOME__ = @json($initialHome);</script>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#0b0f1a] text-slate-100 antialiased selection:bg-cyan-400/30 selection:text-cyan-100">
    <div id="app"></div>
</body>
</html>
