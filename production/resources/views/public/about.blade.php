@extends('public.layout', ['tab' => 'about'])
@section('content')
<article class="pub-section pub-about">
  <div class="pub-eyebrow"><i></i>KHULNA · BANGLADESH</div>
  <h1 class="pub-h1 small"><span>Football turf</span><span class="lime">in Khulna.</span></h1>
  <p class="pub-lead">Khulna Turf is a floodlit <b>7-a-side football turf in Khulna, Bangladesh</b>, open <b>24 hours</b>. Pick a free slot, bring your team and play{{ $from > 0 ? ', from ৳'.number_format($from).' for 90 minutes' : '' }}.</p>

  <div class="about-facts" role="list">
    <div role="listitem"><small>PITCH</small><b>7-a-side football</b></div>
    <div role="listitem"><small>OPEN</small><b>24 hours, every day</b></div>
    <div role="listitem"><small>SLOTS</small><b>16 a day · 90 minutes each</b></div>
    @if ($from > 0)<div role="listitem"><small>PRICE</small><b>From ৳{{ number_format($from) }}</b></div>@endif
    <div role="listitem"><small>NIGHT MATCHES</small><b>Floodlit pitch</b></div>
    @if (! empty($contact['phone']))<div role="listitem"><small>CALL TO BOOK</small><b><a href="tel:{{ $contact['tel'] }}">{{ $contact['phone'] }}</a></b></div>@endif
  </div>
  <div class="about-cta"><a class="pub-btn" href="{{ url('/') }}">See free slots and book</a>
     @if (! empty($place['map']))<a class="pub-btn ghost" href="{{ $place['map'] }}" target="_blank" rel="noopener noreferrer">Open in Google Maps</a>@endif</div>

  <h2 class="pub-h2s">Where is Khulna Turf?</h2>
  <p>{{ ! empty($place['address']) ? $place['address'].', Khulna, Bangladesh.' : 'In Khulna, Bangladesh. The address and the map are at the bottom of this page.' }}</p>

  <h2 class="pub-h2s">Book a football turf in Khulna in three steps</h2>
  <ol class="about-steps">
    <li><b>Choose the day</b> on the <a href="{{ url('/') }}">Slots page</a>. Free slots are green; you can look ahead for the days the turf has opened.</li>
    <li><b>Pick your 90-minute slot.</b> Every slot shows its price. Evening and weekend slots cost more.</li>
    <li><b>Confirm it</b> online, or call the turf. You get a ticket number; show it at the gate.</li>
  </ol>

  <h2 class="pub-h2s">Questions about the turf</h2>
  <div class="about-faq">
    @foreach ($faq as $f)
    <details @if($loop->first) open @endif><summary>{{ $f['q'] }}</summary><p>{{ $f['a'] }}</p></details>
    @endforeach
  </div>

  <h2 class="pub-h2s" lang="bn">খুলনায় ফুটবল টার্ফ: খুলনা টার্ফ</h2>
  <p lang="bn">খুলনা টার্ফ খুলনার একটি ফ্লাডলাইট ৭-এ-সাইড ফুটবল টার্ফ। আমরা ২৪ ঘণ্টা খোলা। দিনে ১৬টি স্লট, প্রতিটি ৯০ মিনিটের।{{ $from > 0 ? ' দাম শুরু ৳'.number_format($from).' থেকে।' : '' }} খুলনায় ফুটবল খেলার জন্য টার্ফ বুক করতে ওপরের বাটনে স্লট দেখুন{{ ! empty($contact['phone']) ? ' বা ফোন করুন '.$contact['phone'] : '' }}।</p>

  <p class="about-more">More from the turf: <a href="{{ route('public.news') }}">news and offers</a> · <a href="{{ route('public.live') }}">live matches</a> · <a href="{{ route('public.store') }}">turf store</a></p>
</article>
@endsection
