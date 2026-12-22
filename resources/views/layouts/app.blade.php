<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#145C54">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="turbo-prefetch" content="false">
    <meta name="turbo-cache-control" content="cache">
    <title>@yield('title', 'Dashboard — ' . config('app.name', 'SIGMA'))</title>


    <link rel="icon"
        href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Cpolygon points='16,2 29,9 29,23 16,30 3,23 3,9' fill='%23145C54'/%3E%3Cpolygon points='16,2 29,9 16,16 3,9' fill='%23C97A2B'/%3E%3C/svg%3E">


    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @stack('styles')
</head>

<body class="@yield('hide_bottom_nav') {{ View::hasSection('hide_bottom_nav') ? 'no-bottom-nav' : '' }}" x-data="{ sidebarOpen: false }"
    :class="{ 'sidebar-open': sidebarOpen }" @keydown.escape.window="sidebarOpen = false">

    <div class="app-shell">


        <div class="sidebar-overlay" x-show="sidebarOpen" @click="sidebarOpen = false" x-cloak x-transition.opacity>
        </div>


        @include('components.sidebar')


        <div class="main-wrapper">


            @include('components.header')


            <main class="main-content" id="main-content">


                @if (session('status') || session('success'))
                    <div class="alert-toast alert-toast-success" role="alert" x-data="{ show: true }" x-show="show">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" class="icon-inline shrink-0">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                            <polyline points="22 4 12 14.01 9 11.01" />
                        </svg>
                        <div class="flex-1">{{ session('status') ?? session('success') }}</div>
                        <button type="button" @click="show = false" class="sigma-toast-close">&times;</button>
                    </div>
                @endif

                @if (session('error'))
                    <div class="alert-toast alert-toast-danger" role="alert" x-data="{ show: true }" x-show="show">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" class="icon-inline shrink-0">
                            <circle cx="12" cy="12" r="10" />
                            <line x1="12" y1="8" x2="12" y2="12" />
                            <line x1="12" y1="16" x2="12.01" y2="16" />
                        </svg>
                        <div class="flex-1">{{ session('error') }}</div>
                        <button type="button" @click="show = false" class="sigma-toast-close">&times;</button>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>

    </div>

    @unless (View::hasSection('hide_bottom_nav'))
        @include('components.mobile-bottom-nav')
        @include('components.mobile-menu-launcher')
    @endunless

    @stack('scripts')
</body>

</html>
