@props([
    'action',
    'resetHref' => null,
    'hasFilters' => false,
])

<form
    method="GET"
    action="{{ $action }}"
    {{ $attributes->merge([
        'class' => 'mb-5 rounded-[4px] border border-hairline bg-surface p-4 shadow-[var(--shadow-editorial-card)]',
    ]) }}
>
    <div class="flex flex-wrap items-end gap-3">
        {{ $slot }}

        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button type="submit" variant="primary" size="sm">
                Filtrar
            </x-ui.button>

            @if ($hasFilters && $resetHref)
                <a
                    href="{{ $resetHref }}"
                    class="inline-flex min-h-[44px] items-center px-2 text-xs font-medium uppercase tracking-[0.14em] text-graphite underline decoration-silver underline-offset-4 hover:text-ink"
                >
                    Limpar
                </a>
            @endif
        </div>
    </div>
</form>
