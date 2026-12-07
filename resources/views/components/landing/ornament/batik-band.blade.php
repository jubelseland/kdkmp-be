@props(['variant' => 1, 'fade' => true, 'flush' => false])

{{-- Pita batik KORPRI sebagai pembatas dekoratif. Gambar diulang ke samping, tingginya diatur lewat class. --}}
{{-- Dengan $fade, kedua ujung memudar agar pola tidak tampak terpotong di dalam kolom. --}}
@php
$fadeMask = 'linear-gradient(to right, transparent, #000 9%, #000 91%, transparent)';
@endphp
<div aria-hidden="true"
  {{ $attributes->class(['bg-repeat-x']) }}
  style="background-image: url('{{ parse_url(asset('assets/images/batik-'.$variant.'.webp'), PHP_URL_PATH) }}'); background-size: auto {{ $flush ? '112%' : '100%' }}; background-position: {{ $flush ? 'center bottom' : 'center' }};{{ $fade ? " -webkit-mask-image: {$fadeMask}; mask-image: {$fadeMask};" : '' }}"></div>
