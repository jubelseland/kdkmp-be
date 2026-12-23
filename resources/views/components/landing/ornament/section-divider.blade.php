@props(['variant' => 1, 'from' => '#eaf1f9', 'to' => '#ffffff'])

{{-- Transisi antar section: pita batik penuh lebar di atas latar yang dibelah dua, warna section atas lalu bawah. --}}
<div aria-hidden="true" style="background: linear-gradient(to bottom, {{ $from }} 50%, {{ $to }} 50%);">
  <x-landing.ornament.batik-band :variant="$variant" :fade="false" class="h-10 sm:h-14" />
</div>
