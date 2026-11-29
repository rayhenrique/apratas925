@props([
    'name',
    'label' => null,
    'id' => null,
    'options' => [],
    'selected' => null,
    'placeholder' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'disabled' => false,
])

@php
    $selectId = $id ?? 'select-'.str_replace(['[', ']', '.'], '-', $name);
    $resolvedError = $error ?? (isset($errors) && $errors->has($name) ? $errors->first($name) : null);
    $currentValue = old($name, $selected);
    $describedBy = collect([
        $hint ? $selectId.'-hint' : null,
        $resolvedError ? $selectId.'-error' : null,
    ])->filter()->implode(' ');

    $selectClasses = 'block w-full min-h-[44px] appearance-none rounded-[4px] border bg-surface py-2.5 pl-3.5 pr-10 text-base sm:text-sm text-ink transition-colors duration-200 focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink disabled:cursor-not-allowed disabled:bg-linen disabled:text-graphite/70 ';
    $selectClasses .= $resolvedError
        ? 'border-status-soldout bg-status-soldout-bg/40'
        : 'border-hairline hover:border-silver focus:border-ink';
@endphp

<div class="w-full space-y-1.5">
    @if ($label)
        <label for="{{ $selectId }}" class="block text-xs font-medium uppercase tracking-[0.12em] text-graphite">
            {{ $label }}
            @if ($required)
                <span class="text-status-soldout" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <div class="relative">
        <select
            id="{{ $selectId }}"
            name="{{ $name }}"
            @required($required)
            @disabled($disabled)
            @if ($resolvedError) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => $selectClasses]) }}
        >
            @if ($placeholder !== null)
                <option value="">{{ $placeholder }}</option>
            @endif

            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected((string) $currentValue === (string) $optionValue)>
                    {{ $optionLabel }}
                </option>
            @endforeach

            {{ $slot }}
        </select>

        <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-graphite" aria-hidden="true">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round">
                <path d="m6 9 6 6 6-6" />
            </svg>
        </span>
    </div>

    @if ($hint)
        <p id="{{ $selectId }}-hint" class="text-xs leading-relaxed text-graphite">
            {{ $hint }}
        </p>
    @endif

    @if ($resolvedError)
        <p id="{{ $selectId }}-error" class="text-xs font-medium text-status-soldout" role="alert">
            {{ $resolvedError }}
        </p>
    @endif
</div>
