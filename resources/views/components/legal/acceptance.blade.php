<div class="space-y-2 text-sm leading-relaxed text-graphite">
    @if (\App\Services\LegalDocuments::published())
        <input type="hidden" name="terms_version" value="{{ \App\Services\LegalDocuments::VERSION }}">
        <input type="hidden" name="privacy_version" value="{{ \App\Services\LegalDocuments::VERSION }}">
        <label class="flex min-h-[44px] items-start gap-3 py-2">
            <input type="checkbox" name="accept_terms" value="1" required @checked(old('accept_terms')) class="mt-1 size-4 shrink-0 accent-ink">
            <span>Aceito os <a class="underline" href="{{ route('legal.termos-de-uso') }}" target="_blank" rel="noopener noreferrer">Termos de Uso</a>.</span>
        </label>
        <label class="flex min-h-[44px] items-start gap-3 py-2">
            <input type="checkbox" name="acknowledge_privacy" value="1" required @checked(old('acknowledge_privacy')) class="mt-1 size-4 shrink-0 accent-ink">
            <span>Estou ciente da <a class="underline" href="{{ route('legal.politica-de-privacidade') }}" target="_blank" rel="noopener noreferrer">Política de Privacidade</a>.</span>
        </label>
    @else
        <p>Consulte os <a class="underline" href="{{ route('legal.termos-de-uso') }}" target="_blank" rel="noopener noreferrer">Termos de Uso</a> e a <a class="underline" href="{{ route('legal.politica-de-privacidade') }}" target="_blank" rel="noopener noreferrer">Política de Privacidade</a>.</p>
    @endif
</div>
