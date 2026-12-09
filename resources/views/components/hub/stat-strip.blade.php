@props(['items'])
<dl class="grid grid-cols-2 gap-px overflow-hidden rounded-2xl bg-sky-200/70 ring-1 ring-sky-200 sm:grid-cols-4">
  @foreach($items as [$value, $label])
    <div class="bg-white/80 px-5 py-4 text-center backdrop-blur">
      <dd class="text-2xl font-extrabold text-[#2872c8] sm:text-3xl">{{ $value }}</dd>
      <dt class="mt-0.5 text-sm font-medium text-slate-600">{{ $label }}</dt>
    </div>
  @endforeach
</dl>
