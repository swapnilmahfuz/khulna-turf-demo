@extends('layouts.app')
@section('title', 'Help · Khulna Turf')
@section('content')
<div class="helphead"><h1>Help <span lang="bn" class="bnonly">/ সাহায্য</span></h1>
  <div class="langsw" role="group" aria-label="Language / ভাষা"><button type="button" class="btn small grey" data-lang-set="en" aria-pressed="true">English</button><button type="button" class="btn small grey" data-lang-set="bn" aria-pressed="false">বাংলা</button></div></div>
<div id="helproot" data-lang="en">
<p class="muted">Type what you want to do, for example <b>void</b>, <b>receipt</b> or <b>cash</b>. Tap a question to read the answer. You see only the questions for what you can do.</p>
<div class="helpbar">
  <input type="search" id="help-q" placeholder="Ask: how do I void a booking?" aria-label="Search the help" autocomplete="off" enterkeyhint="search">
  <p class="muted small" id="help-count" aria-live="polite">{{ $count }} questions</p>
</div>
@foreach ($topics as $topic => $items)
<section class="card wide helptopic" data-topic>
  <h2><span class="l-en">{{ $topic }}</span><span class="l-bn" lang="bn">{{ $items[0]['topic_bn'] }}</span></h2>
  @foreach ($items as $i)
  <details class="faqi" data-find="{{ mb_strtolower($i['q'].' '.$i['a'].' '.$i['k'].' '.$topic.' '.$i['q_bn'].' '.$i['a_bn']) }}" id="q-{{ $i['id'] }}">
    <summary><span class="l-en">{{ $i['q'] }}</span><span class="l-bn" lang="bn">{{ $i['q_bn'] }}</span></summary>
    <p class="l-en">{{ $i['a'] }}</p><p class="l-bn" lang="bn">{{ $i['a_bn'] }}</p>
  </details>
  @endforeach
</section>
@endforeach
<p class="muted" id="help-none" hidden>No question matches. Try one simple word, or ask the Owner. / কোনো প্রশ্ন মেলেনি। একটা সহজ শব্দ লেখো, বা Owner-কে জিজ্ঞেস করো।</p>
</div>
@endsection
