<ul class="divide-y divide-gray-100 text-sm dark:divide-gray-800">
  @foreach ($checks as $check)
    <li class="flex items-start gap-3 py-2">
      @if ($check['passed'])
        <x-filament::icon icon="heroicon-o-check-circle" class="mt-0.5 h-5 w-5 shrink-0 text-success-600 dark:text-success-400" />
      @elseif ($check['required'])
        <x-filament::icon icon="heroicon-o-x-circle" class="mt-0.5 h-5 w-5 shrink-0 text-danger-600 dark:text-danger-400" />
      @else
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="mt-0.5 h-5 w-5 shrink-0 text-warning-600 dark:text-warning-400" />
      @endif
      <div>
        <p class="font-medium text-gray-900 dark:text-gray-100">
          {{ $check['label'] }}
          @unless ($check['required'])
            <span class="text-xs font-normal text-gray-500">(disarankan)</span>
          @endunless
        </p>
        <p class="text-gray-500 dark:text-gray-400">{{ $check['detail'] }}</p>
      </div>
    </li>
  @endforeach
</ul>
