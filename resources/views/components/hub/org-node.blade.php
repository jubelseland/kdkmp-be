@props(['node', 'depth' => 0])
@php
$children = $node['children'] ?? [];
$size = ['7.5rem', '6.5rem', '5.75rem', '5rem'][min($depth, 3)];
$tint = ['bg-white', 'bg-[#cfe4fa]', 'bg-[#e3effc]', 'bg-sky-50'][min($depth, 3)];
@endphp
<li>
  <div class="org-card">
    <span class="org-avatar {{ $tint }} shadow-[0_12px_26px_-12px_rgba(40,114,200,0.5)] ring-4 ring-white {{ $depth === 0 ? 'outline outline-2 outline-offset-2 outline-[#6db3f3]' : '' }}" style="--avatar: {{ $size }}">
      @if($node['emblem'] ?? false)
        <img src="{{ asset('assets/logos/hub-mark.webp') }}" alt="" width="512" height="512" class="size-full object-contain p-[16%]">
      @else
        <svg viewBox="0 0 64 64" class="size-full text-[#2872c8]/60" fill="currentColor" aria-hidden="true"><circle cx="32" cy="24" r="11"/><path d="M8 64c0-14 11-23 24-23s24 9 24 23Z"/></svg>
      @endif
    </span>
    <span class="org-text">
      <span class="block text-base font-semibold leading-snug text-[#1d54a0] lg:text-lg">{{ $node['name'] }}</span>
      <span class="mt-0.5 block text-sm leading-snug text-slate-600 lg:text-base">{{ $node['role'] }}</span>
    </span>
  </div>
  @if($children)
    <ul>@foreach($children as $child)<x-hub.org-node :node="$child" :depth="$depth + 1" />@endforeach</ul>
  @endif
</li>
