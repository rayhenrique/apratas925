@php
    $uploadError = $errors->first('images') ?: $errors->first('images.*') ?: $errors->first('primary_image') ?: $errors->first('image_count');
@endphp

<div id="novas-imagens" class="space-y-4 scroll-mt-24"
    x-data="productImageBatch(@js($imageLimits))"
    @dragover.prevent="dragging = enhanced"
    @dragleave="if (!($event.relatedTarget instanceof Node) || !$el.contains($event.relatedTarget)) dragging = false"
    @drop.prevent="dropFiles($event)"
>
    <div class="space-y-3 rounded-[4px] border border-dashed border-silver bg-linen/50 p-4 sm:p-5"
        :class="{ 'border-ink bg-linen': dragging }">
        <label for="product-image-files" class="block font-medium text-ink">Adicionar fotos (opcional)</label>
        <input id="product-image-files" x-ref="fileInput" type="file" name="images[]" multiple
            accept="image/jpeg,image/png,image/webp"
            @change="chooseFiles($event)" aria-describedby="product-images-hint{{ $uploadError ? ' product-images-error' : '' }}"
            @if ($uploadError) aria-invalid="true" @endif
            class="block min-h-[44px] w-full text-base text-ink file:mr-3 file:cursor-pointer file:rounded-[4px] file:border-0 file:bg-ink file:px-3 file:py-2.5 file:text-sm file:font-medium file:text-surface sm:text-sm">
        <p id="product-images-hint" class="text-xs leading-relaxed text-graphite">
            Até {{ $imageLimits['count'] }} fotos JPEG, PNG ou WebP.
            Máximo de {{ number_format($imageLimits['fileBytes'] / 1048576, 1, ',', '.') }} MB por foto e
            {{ number_format(floor($imageLimits['totalBytes'] / 104857.6) / 10, 1, ',', '.') }} MB no total.
            <span x-cloak x-show="enhanced">Você também pode arrastar os arquivos para esta área.</span>
        </p>
        @if (!empty($hasExistingPrimary))
            <p class="text-xs leading-relaxed text-graphite">As fotos novas entram no fim da galeria. A principal muda se você escolher uma nova.</p>
        @else
            <p class="text-xs leading-relaxed text-graphite">Se você não marcar a principal, a primeira foto da lista será usada.</p>
        @endif
        @if ($uploadError)
            <p id="product-images-error" class="text-sm text-status-soldout" role="alert">
                {{ $uploadError }} Selecione as fotos novamente antes de salvar.
            </p>
        @endif
        <p x-cloak x-show="error" x-text="error" class="text-sm text-status-soldout" role="alert"></p>
    </div>

    <input type="hidden" name="image_count" :value="items.length" :disabled="!enhanced" disabled>
    <input type="hidden" name="primary_image" :value="primaryIndex" :disabled="!enhanced" disabled>
    <p class="sr-only" aria-live="polite" x-text="status"></p>

    <ol x-cloak x-show="items.length" class="space-y-2" aria-label="Fotos selecionadas na ordem de envio">
        <template x-for="(item, index) in items" :key="item.id">
            <li class="rounded-[4px] border border-hairline bg-surface p-3 sm:flex sm:items-center sm:justify-between sm:gap-4">
                <div class="flex min-w-0 items-center gap-3">
                    <img :src="item.url" alt="" class="h-16 w-16 shrink-0 rounded-[2px] bg-media object-contain">
                    <div class="min-w-0">
                        <p class="wrap-anywhere text-sm font-medium text-ink" x-text="item.file.name"></p>
                        <p class="text-xs text-graphite" x-text="positionLabel(item, index)"></p>
                    </div>
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-x-2 sm:mt-0 sm:shrink-0">
                    <button type="button" @click="move(index, -1)" :disabled="index === 0"
                        :aria-label="'Subir ' + item.file.name"
                        class="min-h-[44px] min-w-[44px] text-lg text-ink disabled:opacity-35">↑</button>
                    <button type="button" @click="move(index, 1)" :disabled="index === items.length - 1"
                        :aria-label="'Descer ' + item.file.name"
                        class="min-h-[44px] min-w-[44px] text-lg text-ink disabled:opacity-35">↓</button>
                    <button type="button" @click="choosePrimary(item)" :aria-pressed="primaryId === item.id"
                        :aria-label="'Definir ' + item.file.name + ' como principal'"
                        class="min-h-[44px] px-1.5 text-xs font-medium text-ink underline underline-offset-4 aria-pressed:font-bold">Principal</button>
                    <button type="button" @click="remove(index)" :aria-label="'Remover ' + item.file.name"
                        class="min-h-[44px] px-1.5 text-xs font-medium text-status-soldout underline underline-offset-4">Remover</button>
                </div>
            </li>
        </template>
    </ol>
</div>
