@props([
    'name',
    'label' => null,
    'id' => null,
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'disabled' => false,
])

@php
    $inputId = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name);
    $resolvedError = $error ?? (isset($errors) && $errors->has($name) ? $errors->first($name) : null);
    $describedBy = collect([
        $hint ? $inputId.'-hint' : null,
        $resolvedError ? $inputId.'-error' : null,
    ])->filter()->implode(' ');

    $inputClasses = 'block w-full min-h-[44px] rounded-[4px] border bg-surface px-3.5 py-2.5 text-base sm:text-sm text-ink placeholder:text-graphite/60 transition-colors duration-200 focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink disabled:cursor-not-allowed disabled:bg-linen disabled:text-graphite/70 ';
    $inputClasses .= $resolvedError
        ? 'border-status-soldout bg-status-soldout-bg/40'
        : 'border-hairline hover:border-silver focus:border-ink';
@endphp

<div class="w-full space-y-1.5">
    @if ($label)
        <label for="{{ $inputId }}" class="block text-xs font-medium uppercase tracking-[0.12em] text-graphite">
            {{ $label }}
            @if ($required)
                <span class="text-status-soldout" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <input
        id="{{ $inputId }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ old($name, $value) }}"
        @required($required)
        @disabled($disabled)
        @if ($resolvedError) aria-invalid="true" @endif
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->merge(['class' => $inputClasses]) }}
    >

    @if ($hint)
        <p id="{{ $inputId }}-hint" class="text-xs leading-relaxed text-graphite">
            {{ $hint }}
        </p>
    @endif

    @if ($resolvedError)
        <p id="{{ $inputId }}-error" class="text-xs font-medium text-status-soldout" role="alert">
            {{ $resolvedError }}
        </p>
    @endif
</div>
