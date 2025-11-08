@props([
'title',
'description',
'titleClass' => 'text-zinc-900',
'descriptionClass' => 'text-zinc-600',
])

<div class="flex w-full flex-col text-center">
    <flux:heading size="xl" class="{{ $titleClass }}">{{ $title }}</flux:heading>
    <flux:subheading class="{{ $descriptionClass }}">{{ $description }}</flux:subheading>
</div>