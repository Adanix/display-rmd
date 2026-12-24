<!DOCTYPE html>
<html lang="{{ $mosque->display_language ?? 'id' }}" data-theme="@yield('tv_theme', 'navy')" data-time-mode="@yield('tv_time_mode', 'day')">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', ($mosque->name ?? 'MDIS').' — Layar TV Masjid')</title>
    @fonts
    @vite(['resources/css/tv.css', 'resources/js/tv-player.js'])
</head>
<body class="@yield('body_class')">
    @yield('content')
</body>
</html>
