<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
    <meta name="theme-color" content="#032137">
    @if(request()->getBasePath() === '')
        <link rel="manifest" href="{{ url('manifest.webmanifest') }}">
        <link rel="apple-touch-icon" href="{{ url('pwa/icon-192.png') }}">
    @endif
    <link rel="icon" type="image/png" href="{{ asset('images/seaoil_gas_station.png') }}">
    <title>@yield('title') | {{ config('app.station_name') }}</title>
    @stack('styles')
    @vite(['resources/css/station.css', 'resources/js/station.js'])
</head>
<body class="@yield('station-page-class')">
<a class="visually-hidden-focusable station-skip" href="#station-main">Skip to content</a>
@auth
<div class="station-shell">
    <aside class="offcanvas-lg offcanvas-start station-sidebar" tabindex="-1" id="station-sidebar" aria-labelledby="station-sidebar-label">
        <div class="station-sidebar-inner">
            <div class="station-sidebar-brand">
                <a id="station-sidebar-label" href="{{ url('/') }}" aria-label="SeaOil home">
                    @include('layouts.station-brand')
                    <span class="station-sidebar-name">SeaOil Station</span>
                </a>
                <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#station-sidebar" aria-label="Close menu"></button>
            </div>
            <p class="small px-3">{{ config('app.station_address') }}</p>
            <nav class="station-nav" aria-label="Station navigation">
                @php($navIcons = ['dashboard' => '⌂', 'sales.index' => '▤', 'pos.index' => '▥', 'shift.index' => '◷', 'inventory.index' => '⛽︎', 'delivery.index' => '🚚︎', 'tank.readings' => '◈', 'lubricants.index' => '▧', 'reports.index' => '▤', 'variance.index' => '△', 'users.index' => '♟', 'audit.index' => '☷', 'station.settings' => '⚙︎'])
                @foreach ([
                    'Operations' => [
                        ['dashboard','Dashboard','report.daily'], ['sales.index','Sales','view-sales'], ['pos.index','POS Terminal','pos.use'],
                        ['shift.index','Shifts','shift.view'], ['inventory.index','Fuel Inventory','inventory.view'],
                        ['delivery.index','Deliveries','inventory.view'], ['tank.readings','Tank Readings','dip.view'],
                        ['lubricants.index','Lubricant Reconciliation','inventory.view'],
                    ],
                    'Oversight' => [
                        ['reports.index','Reports','report.daily'], ['variance.index','Variances','view-variances'],
                        ['users.index','Manage Staff','user.manage'], ['audit.index','Audit Logs','audit.view'],
                        ['station.settings','Settings','price.adjust'],
                    ],
                ] as $group => $links)
                    @if (collect($links)->contains(fn ($link) => auth()->user()->can($link[2])))
                        <div class="station-nav-group">{{ $group }}</div>
                        @foreach ($links as [$route, $label, $permission])
                            @can($permission)
                                <a @class(['nav-link','active' => request()->routeIs($route)]) href="{{ route($route) }}"
                                   @if(request()->routeIs($route)) aria-current="page" @endif>
                                    <span class="station-nav-icon" aria-hidden="true">{{ $navIcons[$route] }}</span>{{ $label }}
                                </a>
                            @endcan
                        @endforeach
                    @endif
                @endforeach
            </nav>
        </div>
    </aside>
    <div class="station-workspace">
        <header class="station-header">
            <div class="station-header-title">
                <button type="button" class="btn btn-outline-primary d-lg-none" data-bs-toggle="offcanvas"
                        data-bs-target="#station-sidebar" aria-controls="station-sidebar" aria-expanded="false">Menu</button>
                <div><h1 id="station-title">@yield('title')</h1><span class="station-header-subtitle">@yield('station-subtitle', now(config('app.station_timezone'))->format('M j, Y'))</span></div>
            </div>
            <form action="{{ route('logout') }}" method="post" class="station-account">
                @csrf
                <div class="d-none d-sm-block"><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->getRoleNames()->join(', ') }}</small></div>
                <button class="btn btn-sm btn-outline-primary text-nowrap">Sign out</button>
            </form>
        </header>
@endauth
        <main id="station-main" tabindex="-1" @class(['station-content' => auth()->check(), 'station-guest' => auth()->guest()])>
            <div class="alert alert-warning mb-3 no-print" role="status" data-station-offline hidden>
                You're offline. Connect to the station server to submit changes.
            </div>
            @if(session('success')) <div class="alert alert-success" role="status">{{ session('success') }}</div> @endif
            @php($summaryErrors = collect($errors->messages())->except($inlineErrorKeys ?? [])->flatten(1))
            @if($summaryErrors->isNotEmpty())
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0">@foreach($summaryErrors as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif
            @yield('content')
        </main>
@auth
    </div>
</div>
@endauth
</body>
</html>
