<div class="bg-[#2872c8] px-[6cqw] pb-[14cqw] pt-[12.5cqw]">
        <p class="text-[4.2cqw] text-sky-50">Selamat datang,</p>
        <p class="mt-[0.6cqw] text-[7.6cqw] font-bold leading-none text-white">Anggota</p>
      </div>

      <div class="-mt-[10cqw] px-[4.5cqw]">
        <div class="rounded-[5cqw] bg-gradient-to-br from-[#f5b800] to-[#ffe08a] p-[4.5cqw] text-[#1d54a0] shadow-[0_8px_16px_rgba(7,40,69,0.3)]">
          <div class="flex items-center justify-between">
            <p class="text-[3.6cqw] font-semibold uppercase tracking-wide">Total simpanan</p>
            <span class="rounded-full bg-gradient-to-br from-[#1f6fd0] via-[#3b8fe6] to-[#6db3f3] px-[2.4cqw] py-[0.6cqw] text-[3cqw] font-semibold text-[#ffe08a]">Aktif</span>
          </div>
          <p class="mt-[1.6cqw] text-[9cqw] font-extrabold leading-none tracking-tight">Rp 12.450.000</p>
          <p class="mt-[2cqw] text-[3.2cqw] font-medium opacity-80">Contoh tampilan</p>
        </div>
      </div>

      <div class="mt-[4.5cqw] px-[4.5cqw]">
        <div class="divide-y divide-slate-100 rounded-[4cqw] bg-white px-[4cqw] shadow-sm ring-1 ring-slate-200">
          @foreach([['Simpanan Pokok', 'Rp 500.000'], ['Simpanan Wajib', 'Rp 6.450.000'], ['Simpanan Sukarela', 'Rp 5.500.000']] as [$label, $value])
          <div class="flex items-center justify-between py-[2.8cqw]">
            <span class="text-[3.6cqw] text-slate-500">{{ $label }}</span>
            <span class="text-[3.8cqw] font-bold text-[#2872c8]">{{ $value }}</span>
          </div>
          @endforeach
        </div>
      </div>

      <div class="mt-[4.5cqw] grid grid-cols-4 gap-[2cqw] px-[4.5cqw] text-center">
        @foreach(['Simpanan', 'Pinjaman', 'Berita', 'Bantuan'] as $menu)
        <div>
          <div class="mx-auto flex aspect-square w-full items-center justify-center rounded-[3.4cqw] bg-[#2872c8]/10">
            <span class="h-[4.4cqw] w-[4.4cqw] rounded-[1.2cqw] bg-[#2872c8]"></span>
          </div>
          <p class="mt-[1.2cqw] text-[3.2cqw] font-medium text-slate-600">{{ $menu }}</p>
        </div>
        @endforeach
      </div>

      <div class="mt-[4.5cqw] px-[4.5cqw]">
        <p class="text-[3.8cqw] font-bold text-[#2872c8]">Pengajuan pinjaman</p>
        <div class="mt-[2cqw] rounded-[4cqw] bg-white p-[3.5cqw] shadow-sm ring-1 ring-slate-200">
          <div class="flex items-center gap-[1.4cqw]">
            <span class="h-[1.6cqw] flex-1 rounded-full bg-[#f5b800]"></span>
            <span class="h-[1.6cqw] flex-1 rounded-full bg-[#f5b800]"></span>
            <span class="h-[1.6cqw] flex-1 rounded-full bg-slate-200"></span>
          </div>
          <p class="mt-[2cqw] text-[3.6cqw] font-semibold text-slate-800">Sedang diverifikasi pengurus</p>
        </div>
      </div>

      <div class="mt-[4.5cqw] px-[4.5cqw]">
        <p class="text-[3.8cqw] font-bold text-[#2872c8]">Aktivitas terakhir</p>
        <div class="mt-[2cqw] flex items-center gap-[3cqw] rounded-[4cqw] bg-white p-[3cqw] shadow-sm ring-1 ring-slate-200">
          <span class="flex h-[8cqw] w-[8cqw] shrink-0 items-center justify-center rounded-full bg-emerald-100">
            <svg class="h-[4.4cqw] w-[4.4cqw] text-emerald-600" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
          </span>
          <div class="min-w-0">
            <p class="text-[3.6cqw] font-semibold leading-tight text-slate-800">Simpanan wajib tercatat</p>
            <p class="mt-[0.6cqw] text-[3cqw] text-slate-500">Bulan ini</p>
          </div>
        </div>
      </div>

      <div class="absolute inset-x-0 bottom-0 bg-white/95 pb-[2.4cqw] pt-[2.2cqw] shadow-[0_-1px_0_rgba(15,23,42,0.06)]">
        <div class="flex items-center justify-around px-[4cqw]">
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-[#2872c8]"></span>
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-slate-200"></span>
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-slate-200"></span>
        </div>
        <div class="mt-[2.4cqw] flex justify-center">
          <span class="h-[1.2cqw] w-[28cqw] rounded-full bg-slate-900/70"></span>
        </div>
      </div>
