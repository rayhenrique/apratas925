<aside
    x-data="privacyNotice"
    x-cloak
    x-show="visible"
    :class="{ invisible: covered }"
    aria-label="Privacidade e cookies"
    class="fixed right-[max(1rem,env(safe-area-inset-right))] bottom-[calc(1rem+env(safe-area-inset-bottom))] left-[max(1rem,env(safe-area-inset-left))] z-40 max-h-[calc(100dvh-2rem-env(safe-area-inset-bottom))] overflow-y-auto rounded-[4px] border border-hairline bg-surface p-4 text-ink shadow-[var(--shadow-editorial-drawer)] sm:left-auto sm:w-[360px]"
>
    <div class="flex items-center gap-2">
        <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5Z" />
            <path d="M8.5 8.5h.01M16 15.5h.01M12 12h.01M7.5 14.5h.01M11 17.5h.01" />
        </svg>
        <h2 class="flex-1 font-display text-lg leading-tight">Privacidade e cookies</h2>
        <button type="button" aria-label="Fechar aviso de cookies" @click="dismiss()" class="-my-1 -mr-2 inline-flex size-11 shrink-0 items-center justify-center rounded-[4px] text-graphite hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                <path d="m6 6 12 12M18 6 6 18" />
            </svg>
        </button>
    </div>
    <p class="mt-1.5 text-sm leading-relaxed text-graphite">Utilizamos cookies essenciais para garantir a segurança e o funcionamento da nossa loja.</p>
    <div class="mt-3 flex flex-wrap items-center justify-between gap-x-3">
        <a class="inline-flex min-h-[44px] items-center text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink" href="{{ route('legal.politica-de-cookies') }}">Política de Cookies</a>
        <x-ui.button type="button" variant="secondary" size="sm" @click="dismiss()">Entendi</x-ui.button>
    </div>
</aside>
