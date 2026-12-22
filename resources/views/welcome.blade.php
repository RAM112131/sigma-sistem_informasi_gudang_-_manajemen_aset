<!DOCTYPE html>
<html lang="id">
@include('welcome.partials.head')

<body>
    @php
        $dashboardRoute = null;
        if (auth()->check()) {
            $dashboardName = app(\App\Services\Shared\MenuService::class)->firstDashboardFor(auth()->user());
            $dashboardRoute = $dashboardName === null ? route('pending-access') : route($dashboardName);
        }
    @endphp
    <div class="site-shell">
        @include('welcome.partials.header')
        <main id="main-content">
            @include('welcome.partials.hero')
            @include('welcome.partials.modules')
            @include('welcome.partials.workflow')
        </main>
        @include('welcome.partials.footer')
    </div>
    @include('welcome.partials.bottom-nav')
</body>

</html>
