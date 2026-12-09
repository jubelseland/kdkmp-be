@props(['t'])
<a href="{{ route('portal', $t['slug']) }}" class="group flex flex-col rounded-2xl bg-white p-5 ring-1 ring-sky-100 transition-shadow hover:shadow-lg hover:shadow-sky-900/10">
  <img src="{{ $t['logo'] }}" alt="Logo {{ $t['name'] }}" loading="lazy" width="56" height="56" class="size-14 rounded-xl object-contain">
  <h3 class="mt-4 line-clamp-2 text-lg font-bold leading-snug text-slate-900 group-hover:text-[#2872c8]">{{ $t['name'] }}</h3>
  <p class="mt-1 text-sm text-slate-500">{{ $t['location'] }}</p>
  <p class="mt-1 text-xs font-semibold text-[#2d7fd6]">{{ $t['type'] }}</p>
  <p class="mt-auto pt-4 text-sm font-semibold text-[#2872c8]">{{ \App\Support\HubLanding::number($t['members']) }} anggota &rarr;</p>
</a>
