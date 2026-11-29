@props([
    'title',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'px-6 py-12 text-center']) }}>
    <p class="font-display text-lg font-normal text-ink">{{ $title }}</p>
    @if ($description)
        <p class="mx-auto mt-1.5 max-w-md text-sm text-graphite">{{ $description }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="mt-4 flex justify-center">
            {{ $slot }}
        </div>
    @endif
</div>
