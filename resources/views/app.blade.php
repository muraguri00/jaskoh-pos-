<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        @php
            $currentTenant = app()->bound('currentTenant') ? app('currentTenant') : (auth()->user()?->tenant);
            $tabFavicon = null;
            if ($currentTenant && !empty($currentTenant->settings['logo_path'])) {
                $tabFavicon = \Illuminate\Support\Facades\Storage::disk('public')->url($currentTenant->settings['logo_path']);
            }
        @endphp

        <link rel="icon" id="app-favicon" href="{{ $tabFavicon ?: '/favicon.ico' }}" />

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|inter:400,500,600,700|plus-jakarta-sans:400,500,600,700|space-grotesk:400,500,600,700|urbanist:400,500,600,700|syne:500,600,700|outfit:400,500,600,700|manrope:400,500,600,700|dm-sans:400,500,600,700|sora:400,500,600,700" rel="stylesheet" />

        @routes
        @vite(['resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
