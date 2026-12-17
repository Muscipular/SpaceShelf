<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <style>html { touch-action: pan-x pan-y; }</style>
    <meta name="color-scheme" content="dark">
    <meta name="theme-color" content="#101318">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>SpaceShelf</title>
    @viteReactRefresh
    @vite('resources/nc/main.tsx')
</head>
<body>
    <div id="nc-root"></div>
    <script>window.__NC__ = {{ Illuminate\Support\Js::from($boot) }};</script>
    <noscript>{{ __('nc.javascript') }}</noscript>
</body>
</html>
