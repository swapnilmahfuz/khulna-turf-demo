@extends('layouts.app')
@section('title', 'Help · Khulna Turf')
@section('content')
<h1>Help</h1>
<p class="muted">Type what you want to do, for example <b>void</b>, <b>receipt</b> or <b>cash</b>. Tap a question to read the answer. You see only the questions for what you can do.</p>
<div class="helpbar">
  <input type="search" id="help-q" placeholder="Ask: how do I void a booking?" aria-label="Search the help" autocomplete="off" enterkeyhint="search">
  <p class="muted small" id="help-count" aria-live="polite">{{ $count }} questions</p>
</div>
@foreach ($topics as $topic => $items)
<section class="card wide helptopic" data-topic>
  <h2>{{ $topic }}</h2>
  @foreach ($items as $i)
  <details class="faqi" data-find="{{ mb_strtolower($i['q'].' '.$i['a'].' '.$i['k'].' '.$topic) }}" id="q-{{ $i['id'] }}">
    <summary>{{ $i['q'] }}</summary>
    <p>{{ $i['a'] }}</p>
  </details>
  @endforeach
</section>
@endforeach
<p class="muted" id="help-none" hidden>No question matches. Try one simple word, or ask the Owner.</p>
@endsection
