<aside x-data="privacyNotice" x-cloak x-show="visible" aria-label="Privacidade e cookies" class="border-b border-divider bg-linen">
    <div class="editorial-container flex flex-wrap items-center justify-between gap-x-5 gap-y-3 py-4">
        <div class="min-w-0 flex-1 basis-64 space-y-1 text-sm text-graphite">
            <p class="font-medium text-ink">Privacidade e cookies</p>
            <p>Utilizamos cookies essenciais para garantir a segurança, manter sua sessão e permitir o funcionamento da sacola de compras.</p>
            <p>
                <a class="inline-flex min-h-[44px] items-center underline underline-offset-4" href="{{ route('legal.politica-de-privacidade') }}">Política de Privacidade</a>
                <span aria-hidden="true"> · </span>
                <a class="inline-flex min-h-[44px] items-center underline underline-offset-4" href="{{ route('legal.politica-de-cookies') }}">Política de Cookies</a>
            </p>
        </div>
        <x-ui.button type="button" variant="secondary" @click="dismiss()">Entendi</x-ui.button>
    </div>
</aside>
