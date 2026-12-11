@if(count($tenants))
  <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
    @foreach($tenants as $t)<x-hub.tenant-card :t="$t" />@endforeach
  </div>
@else
  <p class="rounded-2xl bg-white p-8 text-center text-slate-600 ring-1 ring-sky-100">Koperasi tidak ditemukan.</p>
@endif
