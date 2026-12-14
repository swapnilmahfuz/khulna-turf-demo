<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#174e3b">
<meta name="csrf-token" content="{{ csrf_token() }}">
@auth<meta name="server-now" content="{{ (int) round(microtime(true) * 1000) }}">@endauth
<title>@yield('title', 'Khulna Turf')</title>
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48"><link rel="icon" type="image/png" href="{{ asset('img/icon-192.png') }}" sizes="192x192"><link rel="apple-touch-icon" href="{{ asset('img/apple-touch-icon.png') }}">
<link rel="stylesheet" href="{{ \App\Support\Assets::url('css/app.css') }}">
<link rel="stylesheet" href="{{ \App\Support\Assets::url('css/datepop.css') }}">
</head>
<body>
@auth
@php
    $me = auth()->user();
    $navGroups = \App\Support\StaffNav::groups($me);
    $navTabs = \App\Support\StaffNav::tabs($me);
    $heading = trim(\Illuminate\Support\Str::before($__env->yieldContent('title') ?: 'Khulna Turf', ' ·'));
    $roleName = ucfirst(str_replace('_', ' ', $me->role));
    $isOn = fn (array $patterns): bool => request()->routeIs(...$patterns);
    $tabOn = collect($navTabs)->contains(fn ($t) => $isOn($t['active']));
@endphp
<div class="shell">
  <aside class="side">
    <a class="brand" href="{{ route('dashboard') }}"><img src="{{ asset('img/khulna-turf-logo.png') }}" alt="" width="44" height="44"><span>KHULNA TURF<small>CLUB MANAGEMENT</small></span></a>
    <nav class="sidenav" aria-label="Main">
      @foreach ($navGroups as $groupName => $items)
        <p class="navlabel">{{ $groupName }}</p>
        @foreach ($items as $it)
          <a href="{{ route($it['route']) }}" class="{{ $isOn($it['active']) ? 'on' : '' }}" @if ($isOn($it['active'])) aria-current="page" @endif>@include('partials.icon', ['n' => $it['icon']])<span>{{ $it['label'] }}</span></a>
        @endforeach
      @endforeach
    </nav>
    <div class="who"><a class="avatarlink" href="{{ route('profile') }}" aria-label="Your profile and photo">@include('partials.avatar', ['user' => $me])</a><a class="whotext" href="{{ route('profile') }}">{{ $me->name }}<small>{{ $roleName }}</small></a>
      <form method="post" action="{{ route('logout') }}">@csrf<button class="iconbtn" title="Log out" aria-label="Log out">@include('partials.icon', ['n' => 'logout'])</button></form>
    </div>
  </aside>

  <div class="workspace">
    <header class="topbar">
      <a class="mobilebrand" href="{{ route('dashboard') }}"><img src="{{ asset('img/khulna-turf-logo.png') }}" alt="Khulna Turf" width="34" height="34"></a>
      <div class="crumb"><span class="crumb-root">Workspace</span><span class="crumb-sep">/</span><b>{{ $heading }}</b></div>
      <div class="topright">
        <a class="pubbtn" href="{{ url('/') }}" target="_blank" rel="noopener">Public site @include('partials.icon', ['n' => 'ext'])</a>
        <a class="userchip" href="{{ route('profile') }}" aria-label="Your profile and photo">@include('partials.avatar', ['user' => $me])<span>{{ $me->name }}<small>{{ $roleName }}</small></span></a>
      </div>
    </header>
    <div class="clockwarn" id="clockwarn" role="alert" hidden><div><b>The clock of this phone / PC looks wrong.</b> <span id="clockwarn-text"></span></div><button type="button" class="clockx" id="clockwarn-x" aria-label="Hide this warning">×</button></div>
    <main class="main">
      @if (session('status'))<div class="flash ok" role="status">{{ session('status') }}</div>@endif
      @if ($errors->any())<div class="flash bad" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
      @yield('content')
    </main>
  </div>

  <nav class="tabs" aria-label="Main">
    @foreach ($navTabs as $t)
      <a href="{{ route($t['route']) }}" class="{{ $isOn($t['active']) ? 'on' : '' }}" @if ($isOn($t['active'])) aria-current="page" @endif><i>@include('partials.icon', ['n' => $t['icon']])</i><span>{{ $t['label'] }}</span></a>
    @endforeach
    <button type="button" class="tabmore{{ $tabOn ? '' : ' on' }}" id="more-open" aria-haspopup="dialog" aria-expanded="false" aria-controls="more-sheet"><i>@include('partials.icon', ['n' => 'more'])</i><span>More</span></button>
  </nav>

  <div class="sheet" id="more-sheet" role="dialog" aria-modal="true" aria-label="All menus" hidden>
    <div class="sheet-bg" data-close></div>
    <div class="sheet-panel">
      <div class="sheet-head"><a class="avatarlink" href="{{ route('profile') }}" aria-label="Your profile and photo">@include('partials.avatar', ['user' => $me])</a><a class="whotext" href="{{ route('profile') }}">{{ $me->name }}<small>{{ $roleName }}</small></a>
        <button type="button" class="iconbtn" data-close aria-label="Close">@include('partials.icon', ['n' => 'close'])</button></div>
      <div class="sheet-help">
        <input type="search" id="faq-q" placeholder="Ask: how do I void a booking?" aria-label="Ask a question" autocomplete="off" enterkeyhint="search" data-url="{{ route('help.json') }}" data-page="{{ route('help') }}">
        <div id="faq-res" class="faq-res" hidden aria-live="polite"></div>
      </div>
      <div id="sheet-menu">
      @foreach ($navGroups as $groupName => $items)
        <p class="navlabel">{{ $groupName }}</p>
        <div class="sheet-grid">
          @foreach ($items as $it)
            <a href="{{ route($it['route']) }}" class="{{ $isOn($it['active']) ? 'on' : '' }}">@include('partials.icon', ['n' => $it['icon']])<span>{{ $it['label'] }}</span></a>
          @endforeach
        </div>
      @endforeach
      </div>
      <div class="sheet-foot">
        <a class="btn grey small" href="{{ url('/') }}" target="_blank" rel="noopener">Public site</a>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="btn small danger">Log out</button></form>
      </div>
    </div>
  </div>
</div>
@else
<main class="auth">@yield('content')</main>
@endauth
<script src="{{ \App\Support\Assets::url('js/dates.js') }}" defer></script>
<script src="{{ \App\Support\Assets::url('js/confirm.js') }}" defer></script>
<script src="{{ \App\Support\Assets::url('js/nav.js') }}" defer></script>
<script src="{{ \App\Support\Assets::url('js/help.js') }}" defer></script>
@stack('scripts')
</body>
</html>
