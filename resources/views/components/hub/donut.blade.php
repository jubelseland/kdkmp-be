@props(['segments', 'label' => 'Ringkasan', 'unit' => '', 'compact' => false])
@php
  // Setiap segmen: bulat di ujung, ada celah antarsegmen, bisa diklik untuk diaktifkan.
  $total = max(1, array_sum(array_column($segments, 'value')));
  $r = 40; $c = 2 * M_PI * $r; $gap = 15; $acc = 0; $arcs = [];
  foreach ($segments as $i => $seg) {
    $share = $seg['value'] / $total * $c;
    $len = max(0.1, $share - $gap);
    $arcs[] = ['len' => $len, 'offset' => -($acc + $gap / 2), 'pct' => round($seg['value'] / $total * 100)] + $seg;
    $acc += $share;
  }
@endphp
<div x-data="{ active: null }" class="flex flex-wrap items-center {{ $compact ? 'gap-3' : 'gap-6' }}">
  <div class="relative shrink-0 {{ $compact ? 'size-28' : 'size-44' }}">
    <svg viewBox="0 0 100 100" class="size-full -rotate-90" role="img" aria-label="{{ $label }}">
      @foreach($arcs as $i => $a)
        <circle cx="50" cy="50" r="{{ $r }}" fill="none" stroke="{{ $a['color'] }}" stroke-linecap="round"
          stroke-dasharray="{{ $a['len'] }} {{ $c }}" stroke-dashoffset="{{ $a['offset'] }}"
          class="cursor-pointer outline-none transition-all duration-300 focus-visible:opacity-100"
          :stroke-width="active === {{ $i }} ? 15 : 11"
          :opacity="active === null || active === {{ $i }} ? 1 : .35"
          tabindex="0" role="button" aria-label="{{ $a['label'] }}: {{ $a['pct'] }}%"
          @click="active = active === {{ $i }} ? null : {{ $i }}"
          @keydown.enter.prevent="active = active === {{ $i }} ? null : {{ $i }}"
          @keydown.space.prevent="active = active === {{ $i }} ? null : {{ $i }}"></circle>
      @endforeach
    </svg>
    <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
      @foreach($arcs as $i => $a)
        <template x-if="active === {{ $i }}"><div><p class="text-2xl font-extrabold text-[#1d54a0]">{{ $a['pct'] }}%</p><p class="max-w-[6rem] text-[11px] font-semibold leading-tight text-slate-500">{{ $a['label'] }}</p></div></template>
      @endforeach
      <template x-if="active === null"><div><p class="text-2xl font-extrabold text-[#1d54a0]">{{ \App\Support\HubLanding::number((int) $total) }}</p><p class="text-[11px] font-semibold text-slate-500">{{ $unit ?: 'Total' }}</p></div></template>
    </div>
  </div>
  <ul class="{{ $compact ? 'flex flex-wrap gap-x-1 text-xs' : 'space-y-1 text-sm' }} font-semibold text-slate-600">
    @foreach($arcs as $i => $a)
      <li><button type="button" class="flex items-center gap-2 rounded-lg px-2 py-1 transition hover:bg-sky-50" :class="active === {{ $i }} && 'bg-sky-100 text-[#1d54a0]'" @click="active = active === {{ $i }} ? null : {{ $i }}">
        <i class="inline-block size-2.5 rounded-full" style="background: {{ $a['color'] }}"></i>{{ $a['label'] }}<span class="text-slate-400">{{ $a['pct'] }}%</span>
      </button></li>
    @endforeach
  </ul>
</div>
