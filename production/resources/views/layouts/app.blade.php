<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'Khulna Turf')</title>
<link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
@auth
<div class="shell">
  <aside class="side">
    <a class="brand" href="{{ route('dashboard') }}">KHULNA TURF<small>CLUB MANAGEMENT</small></a>
    <a class="publiclink" href="{{ url('/') }}" target="_blank" rel="noopener">Public site ↗</a>
    <nav>
      <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'on' : '' }}">Dashboard</a>
      @can('booking.view')<a href="{{ route('calendar') }}" class="{{ request()->routeIs('calendar','bookings.create','bookings.show','bookings.receipt') ? 'on' : '' }}">Bookings</a><a href="{{ route('bookings.index') }}" class="{{ request()->routeIs('bookings.index') ? 'on' : '' }}">Find booking</a>@endcan
      @can('qr.verify')<a href="{{ route('verify.form') }}" class="{{ request()->routeIs('verify.*') ? 'on' : '' }}">Verify QR</a>@endcan
      @can('retail.checkout')<a href="{{ route('pos') }}" class="{{ request()->routeIs('pos*') ? 'on' : '' }}">Shop (POS)</a>@endcan
      @can('inventory.manage')<a href="{{ route('products') }}" class="{{ request()->routeIs('products*') ? 'on' : '' }}">Products</a>@endcan
      @can('expense.add')<a href="{{ route('expenses') }}" class="{{ request()->routeIs('expenses*') ? 'on' : '' }}">Expenses</a>@endcan
      @can('cash.count')<a href="{{ route('cash') }}" class="{{ request()->routeIs('cash*') ? 'on' : '' }}">Daily cash</a>@endcan
      @can('reports.finance')<a href="{{ route('reports') }}" class="{{ request()->routeIs('reports') ? 'on' : '' }}">Reports</a>@elsecan('report.daily')<a href="{{ route('reports.daily') }}" class="{{ request()->routeIs('reports.daily') ? 'on' : '' }}">Daily report</a>@endcan
      @can('maintenance.manage')<a href="{{ route('maintenance') }}" class="{{ request()->routeIs('maintenance*') ? 'on' : '' }}">Maintenance</a>@endcan
      @can('scoreboard.control')<a href="{{ route('scoreboard') }}" class="{{ request()->routeIs('scoreboard') ? 'on' : '' }}">Scoreboard</a>@endcan
      @can('news.manage')<a href="{{ route('admin.news') }}" class="{{ request()->routeIs('admin.news*','admin.feed*') ? 'on' : '' }}">Feed</a>@endcan
      @can('streaming.manage')<a href="{{ route('admin.live') }}" class="{{ request()->routeIs('admin.live*') ? 'on' : '' }}">Live control</a>@endcan
      @can('staff.manage')<a href="{{ route('staff') }}" class="{{ request()->routeIs('staff*') ? 'on' : '' }}">Staff</a>@endcan
      @if (in_array(auth()->user()?->role, ['owner', 'staff'], true))<a href="{{ route('online') }}" class="{{ request()->routeIs('online*') ? 'on' : '' }}">Online</a>@endif
      @if (auth()->user()?->role === 'owner')<a href="{{ route('admin.health') }}" class="{{ request()->routeIs('admin.health') ? 'on' : '' }}">Health</a>@endif
      @can('audit.view')<a href="{{ route('audit') }}" class="{{ request()->routeIs('audit') ? 'on' : '' }}">Audit</a>@endcan
      @can('prices.edit')<a href="{{ route('prices') }}" class="{{ request()->routeIs('prices') ? 'on' : '' }}">Prices</a>@endcan
      @can('settings.manage')<a href="{{ route('settings') }}" class="{{ request()->routeIs('settings') ? 'on' : '' }}">Settings</a>@endcan
    </nav>
    <div class="who">{{ auth()->user()->name }}<small>{{ ucfirst(str_replace('_', ' ', auth()->user()->role)) }}</small>
      <form method="post" action="{{ route('logout') }}">@csrf<button class="link">Log out</button></form>
    </div>
  </aside>
  <main class="main">
    @if (session('status'))<div class="flash ok" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="flash bad" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    @yield('content')
  </main>
  <nav class="tabs" aria-label="Main">
    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'on' : '' }}">Home</a>
    @can('booking.view')<a href="{{ route('calendar') }}" class="{{ request()->routeIs('calendar','bookings.*') ? 'on' : '' }}">Book</a>@endcan
    @can('qr.verify')<a href="{{ route('verify.form') }}" class="{{ request()->routeIs('verify.*') ? 'on' : '' }}">Verify</a>@endcan
    @can('retail.checkout')<a href="{{ route('pos') }}" class="{{ request()->routeIs('pos*') ? 'on' : '' }}">Shop</a>@endcan
    @can('cash.count')<a href="{{ route('cash') }}" class="{{ request()->routeIs('cash*','expenses*','reports*','products*') ? 'on' : '' }}">Money</a>@endcan
    @can('scoreboard.control')<a href="{{ route('scoreboard') }}" class="{{ request()->routeIs('scoreboard') ? 'on' : '' }}">Score</a>@endcan
    @can('staff.manage')<a href="{{ route('staff') }}" class="{{ request()->routeIs('staff*','maintenance*','admin.*','audit','online*') ? 'on' : '' }}">Admin</a>@endcan
    @can('settings.manage')<a href="{{ route('settings') }}" class="{{ request()->routeIs('settings') ? 'on' : '' }}">Settings</a>@endcan
    <form method="post" action="{{ route('logout') }}" class="tabout">@csrf<button class="link">Log out</button></form>
  </nav>
</div>
@else
<main class="auth">@yield('content')</main>
@endauth
<script src="{{ asset('js/confirm.js') }}" defer></script>
@stack('scripts')
</body>
</html>
