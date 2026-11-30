<div class="space-y-3">
    <x-ui.input
        name="cover"
        id="cover"
        type="file"
        label="Capa da coleção (opcional)"
        hint="Use uma fotografia JPEG, PNG ou WebP de até 5 MB. A capa aparece na página inicial."
        accept="image/jpeg,image/png,image/webp"
    />

    @if ($coverUrl = ($category ?? null)?->coverUrl())
        <img src="{{ $coverUrl }}" alt="Capa atual de {{ $category->name }}" width="144" height="115" class="aspect-[5/4] w-36 border border-hairline object-cover" loading="lazy" decoding="async">
        <label class="flex min-h-[44px] items-center gap-2 text-sm text-ink">
            <input type="checkbox" name="remove_cover" value="1" @checked(old('remove_cover')) class="accent-ink">
            Remover capa atual
        </label>
        @error('remove_cover')
            <p class="text-xs text-status-soldout" role="alert">{{ $message }}</p>
        @enderror
    @endif
</div>
