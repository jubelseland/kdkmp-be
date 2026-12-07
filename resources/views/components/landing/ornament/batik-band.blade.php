@props(['variant' => 1, 'fade' => true, 'flush' => false])

{{-- Pita batik KORPRI sebagai pembatas dekoratif. Gambar diulang ke samping, tingginya diatur lewat class. --}}
{{-- Dengan $fade, kedua ujung memudar agar pola tidak tampak terpotong di dalam kolom. --}}
{{-- Dengan $flush, ruang kosong di bawah gambar dipotong supaya pola menempel ke tepi bawah. --}}
@php
$fadeMask = 'linear-gradient(to right, transparent, #000 9%, #000 91%, transparent)';
$url = parse_url(asset('assets/images/batik-'.$variant.'.webp'), PHP_URL_PATH);
$gap = [1 => 0.095, 2 => 0.088, 3 => 0.032][$variant] ?? 0.09;
@endphp
@if ($flush)
<div aria-hidden="true" {{ $attributes->class(['relative overflow-hidden']) }}>
  <div class="absolute inset-x-0 top-0 bg-repeat-x"
    style="height: {{ round(100 / (1 - $gap), 2) }}%; background-image: url('{{ $url }}'); background-size: auto 100%; background-position: center top;"></div>
</div>
@else
<div aria-hidden="true"
  {{ $attributes->class(['bg-repeat-x']) }}
  style="background-image: url('{{ $url }}'); background-size: auto 100%; background-position: center;{{ $fade ? " -webkit-mask-image: {$fadeMask}; mask-image: {$fadeMask};" : '' }}"></div>
@endif
