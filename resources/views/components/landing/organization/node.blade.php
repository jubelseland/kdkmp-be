@props(['node', 'depth' => 0])

@php
$children = $node['children'] ?? [];
$emblem = $node['emblem'] ?? false;
// Ukuran foto mengecil per tingkat; tint pembeda tiap tingkat.
$size = ['8rem', '7rem', '6.25rem', '5.5rem'][min($depth, 3)];
$tint = ['bg-white', 'bg-[#f3e6b0]', 'bg-[#d9e6f7]', 'bg-slate-200'][min($depth, 3)];
@endphp

<li>
  <div class="org-card">
    <span class="org-avatar {{ $tint }} shadow-[0_14px_30px_-10px_rgba(7,40,69,0.45)] ring-4 ring-white {{ $depth === 0 ? 'outline outline-2 outline-offset-2 outline-[#c9a227]' : '' }}"
      style="--avatar: {{ $size }}">
      @if($emblem)
      <img src="{{ asset('assets/logos/logo-digikop-mark.svg') }}" alt="" width="671" height="574" class="size-full object-contain p-[18%]">
      @else
      <svg viewBox="0 0 64 64" class="size-full text-[#0b3a6e]/70" fill="currentColor" aria-hidden="true">
        <circle cx="32" cy="24" r="11"/>
        <path d="M8 64c0-14 11-23 24-23s24 9 24 23Z"/>
      </svg>
      @endif
    </span>
    <span class="org-text">
      <span class="block text-base font-semibold leading-snug text-[#0b3a6e] lg:text-lg">{{ $node['name'] }}</span>
      <span class="mt-0.5 block text-sm leading-snug text-slate-600 lg:text-base">{{ $node['role'] }}</span>
    </span>
  </div>

  @if($children)
  <ul>
    @foreach($children as $child)
    <x-landing.organization.node :node="$child" :depth="$depth + 1" />
    @endforeach
  </ul>
  @endif
</li>
