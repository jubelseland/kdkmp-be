<div class="bg-[#2872c8] px-[6cqw] pb-[5cqw] pt-[12.5cqw]">
        <p class="text-[4cqw] font-medium text-[#ffe08a]">Koperasi Hub</p>
        <p class="mt-[0.8cqw] text-[7.4cqw] font-bold leading-none text-white">Pinjaman</p>
      </div>

      <div class="space-y-[3cqw] px-[4.5cqw] pt-[4cqw]">
        <div class="rounded-[4cqw] bg-white p-[4cqw] shadow-sm ring-1 ring-slate-200">
          <p class="text-[3.2cqw] font-semibold uppercase tracking-wide text-slate-500">Status pengajuan</p>
          <p class="mt-[1cqw] text-[4.8cqw] font-bold leading-tight text-[#2872c8]">Sedang diverifikasi pengurus</p>
          <ol class="relative mt-[4.5cqw] space-y-[3.6cqw]">
            <span class="absolute bottom-[3.5cqw] left-[3.5cqw] top-[3.5cqw] w-[0.6cqw] -translate-x-1/2 bg-slate-200" aria-hidden="true"></span>
            @foreach([['Diajukan', 'done'], ['Diverifikasi pengurus', 'now'], ['Disetujui', 'todo'], ['Dicairkan', 'todo']] as [$label, $state])
            <li class="relative flex items-center gap-[3cqw]">
              <span class="flex h-[7cqw] w-[7cqw] shrink-0 items-center justify-center rounded-full text-[3.4cqw] font-bold {{ $state === 'done' ? 'bg-emerald-100 text-emerald-600' : ($state === 'now' ? 'bg-[#f5b800] text-[#1d54a0]' : 'bg-slate-100 text-slate-400') }}">
                @if($state === 'done')
                <svg class="h-[4cqw] w-[4cqw]" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                @else
                {{ $loop->iteration }}
                @endif
              </span>
              <span class="text-[3.8cqw] {{ $state === 'now' ? 'font-bold text-[#2872c8]' : ($state === 'done' ? 'font-medium text-slate-700' : 'text-slate-400') }}">{{ $label }}</span>
            </li>
            @endforeach
          </ol>
        </div>

        <div class="flex items-center justify-between rounded-[4cqw] bg-white p-[3.5cqw] shadow-sm ring-1 ring-slate-200">
          <div class="min-w-0">
            <p class="text-[3.8cqw] font-bold leading-tight text-[#2872c8]">Kelengkapan berkas</p>
            <p class="mt-[0.8cqw] text-[3.2cqw] text-slate-500">Dicek oleh pengurus</p>
          </div>
          <span class="rounded-full bg-emerald-100 px-[2.6cqw] py-[0.8cqw] text-[3.2cqw] font-semibold text-emerald-700">Lengkap</span>
        </div>
      </div>
      <div class="absolute inset-x-0 bottom-0 bg-white/95 pb-[2.4cqw] pt-[2.2cqw] shadow-[0_-1px_0_rgba(15,23,42,0.06)]">
        <div class="flex items-center justify-around px-[4cqw]">
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-slate-200"></span>
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-slate-200"></span>
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-[#2872c8]"></span>
        </div>
        <div class="mt-[2.4cqw] flex justify-center">
          <span class="h-[1.2cqw] w-[28cqw] rounded-full bg-slate-900/70"></span>
        </div>
      </div>
