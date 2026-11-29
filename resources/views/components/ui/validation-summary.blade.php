@props([
    'messages' => null,
    'title' => 'Revise os campos abaixo antes de continuar:',
])

@php
    $items = is_array($messages)
        ? array_values(array_filter($messages, static fn ($m): bool => is_string($m) && trim($m) !== ''))
        : (isset($errors) && $errors->any() ? $errors->all() : []);
@endphp

@if ($items !== [])
    <x-ui.alert variant="error" :title="$title" {{ $attributes }}>
        <ul class="mt-1 list-disc space-y-1 pl-4 text-xs sm:text-sm">
            @foreach ($items as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </x-ui.alert>
@endif
