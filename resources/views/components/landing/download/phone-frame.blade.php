@props(['side' => 'left', 'plain' => false])

<div {{ $attributes->class(['aspect-[9/18.5] [container-type:inline-size]']) }} aria-hidden="true">
  <div class="relative h-full rounded-[15cqw] bg-gradient-to-b from-slate-200 via-slate-500 to-slate-400 p-[0.9cqw] {{ $plain ? 'shadow-[0_0_0_1px_rgba(40,114,200,0.18)]' : 'shadow-[0_30px_46px_rgba(0,0,0,0.5)]' }}">
    @if($side === 'left')
    <span class="absolute -left-[0.7cqw] top-[22cqw] h-[8cqw] w-[1cqw] rounded-l bg-slate-400"></span>
    <span class="absolute -left-[0.7cqw] top-[33cqw] h-[14cqw] w-[1cqw] rounded-l bg-slate-400"></span>
    @else
    <span class="absolute -right-[0.7cqw] top-[28cqw] h-[16cqw] w-[1cqw] rounded-r bg-slate-400"></span>
    @endif

    <div class="h-full rounded-[14.2cqw] bg-black p-[1.8cqw]">
      <div class="relative h-full overflow-hidden rounded-[12.6cqw] bg-slate-50">
        <div class="absolute left-1/2 top-[2.6cqw] z-30 h-[6.4cqw] w-[25cqw] -translate-x-1/2 rounded-full bg-black"></div>
        <div class="absolute inset-x-0 top-0 z-30 flex items-center justify-between px-[8cqw] pt-[3.4cqw] text-[3.8cqw] font-semibold text-white">
          <span>9:41</span>
          <span class="flex items-center gap-[1.4cqw]">
            <span class="flex items-end gap-[0.5cqw]">
              <span class="h-[1.4cqw] w-[0.8cqw] rounded-[0.2cqw] bg-white"></span>
              <span class="h-[2cqw] w-[0.8cqw] rounded-[0.2cqw] bg-white"></span>
              <span class="h-[2.6cqw] w-[0.8cqw] rounded-[0.2cqw] bg-white"></span>
              <span class="h-[3.2cqw] w-[0.8cqw] rounded-[0.2cqw] bg-white"></span>
            </span>
            <span class="relative h-[2.8cqw] w-[5.4cqw] rounded-[0.9cqw] border border-white/80 p-[0.3cqw]">
              <span class="block h-full w-4/5 rounded-[0.5cqw] bg-white"></span>
            </span>
          </span>
        </div>
        {{ $slot }}
      </div>
    </div>
  </div>
</div>
