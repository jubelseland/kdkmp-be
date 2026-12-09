<div class="bg-[#2872c8] px-[6cqw] pb-[5cqw] pt-[12.5cqw]">
        <p class="text-[4cqw] font-medium text-[#ffe08a]">Koperasi Hub</p>
        <p class="mt-[0.8cqw] text-[7.4cqw] font-bold leading-none text-white">Pengumuman</p>
      </div>

      <div class="space-y-[3cqw] px-[4.5cqw] pt-[4cqw]">
        @foreach([
          ['Terbaru', 'Rapat Anggota Tahunan', 'Undangan dan bahan rapat untuk seluruh anggota.'],
          [null, 'Pendaftaran anggota baru', 'Daftar lewat aplikasi, pantau statusnya di sana.'],
          [null, 'Layanan pengadaan', 'Pengajuan pengadaan barang dan jasa melalui koperasi.'],
          [null, 'Info simpan pinjam', 'Ketentuan terbaru dari pengurus koperasi.'],
          [null, 'Kepemilikan kendaraan', 'Skema kepemilikan kendaraan melalui koperasi.'],
        ] as [$badge, $title, $text])
        <div class="rounded-[4cqw] bg-white p-[3.5cqw] shadow-sm ring-1 ring-slate-200">
          @if($badge)
          <span class="inline-block rounded-full bg-[#f5b800]/20 px-[2.4cqw] py-[0.6cqw] text-[3.2cqw] font-semibold text-[#8a6a00]">{{ $badge }}</span>
          @endif
          <p class="{{ $badge ? 'mt-[1.6cqw] ' : '' }}text-[4.6cqw] font-bold leading-tight text-[#2872c8]">{{ $title }}</p>
          <p class="mt-[1cqw] text-[3.4cqw] leading-snug text-slate-500">{{ $text }}</p>
        </div>
        @endforeach
      </div>
      <div class="absolute inset-x-0 bottom-0 bg-white/95 pb-[2.4cqw] pt-[2.2cqw] shadow-[0_-1px_0_rgba(15,23,42,0.06)]">
        <div class="flex items-center justify-around px-[4cqw]">
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-slate-200"></span>
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-[#2872c8]"></span>
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-slate-200"></span>
        </div>
        <div class="mt-[2.4cqw] flex justify-center">
          <span class="h-[1.2cqw] w-[28cqw] rounded-full bg-slate-900/70"></span>
        </div>
      </div>
