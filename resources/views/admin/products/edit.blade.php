@extends('layouts.admin')

@section('title', 'Editar Produto — Administração A. Pratas 925')

@php
    $categoryOptions = $categories->pluck('name', 'id')->all();
    $maxImageMb = round(((int) config('store.images.max_kb', 5120)) / 1024, 1);
    $minImageW = (int) config('store.images.min_width', 100);
    $maxImageW = (int) config('store.images.max_width', 4096);
@endphp

@section('content')
    <x-admin.page-header
        eyebrow="Catálogo · Prata {{ $product->material_purity }}"
        title="Editar Produto: {{ $product->name }}"
        subtitle="Gerencie informações comerciais, fotografias, variações/SKUs e ajustes transacionais de estoque."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Produtos', 'href' => route('admin.products.index')],
            ['label' => $product->name],
        ]"
    >
        <x-slot:actions>
            @if ($product->is_active && ! $product->trashed())
                <x-ui.button :href="route('products.show', $product->slug)" target="_blank" rel="noopener noreferrer" variant="subtle" size="sm">
                    Ver na loja
                </x-ui.button>
            @endif
            <x-ui.button :href="route('admin.products.index')" variant="secondary" size="sm">
                Voltar
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Navegação interna por seções --}}
    <nav aria-label="Seções do produto" class="mb-6 flex flex-wrap gap-2">
        <a href="#dados-produto" class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-4 text-xs font-medium uppercase tracking-[0.14em] text-ink hover:border-silver">
            1. Informações &amp; Preço
        </a>
        <a href="#imagens-produto" class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-4 text-xs font-medium uppercase tracking-[0.14em] text-ink hover:border-silver">
            2. Imagens ({{ $product->images->count() }})
        </a>
        <a href="#variacoes-estoque" class="inline-flex min-h-[44px] items-center rounded-[4px] border border-hairline bg-surface px-4 text-xs font-medium uppercase tracking-[0.14em] text-ink hover:border-silver">
            3. Variações &amp; Estoque ({{ $product->variants->count() }})
        </a>
    </nav>

    <div class="space-y-8">
        {{-- Seção 1: Informações e Preço Base --}}
        <x-admin.section-card id="dados-produto" eyebrow="Seção 1" title="Informações Principais e Preço Base">
            <form method="POST" action="{{ route('admin.products.update', $product) }}" class="space-y-5">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.select
                        name="category_id"
                        id="category_id"
                        label="Categoria"
                        :options="$categoryOptions"
                        :selected="$product->category_id"
                        required
                    />

                    <x-ui.input
                        name="material_purity"
                        id="material_purity"
                        label="Pureza do Material"
                        :value="$product->material_purity"
                        required
                    />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.input
                        name="name"
                        id="name"
                        label="Nome do Produto"
                        :value="$product->name"
                        required
                    />

                    <x-ui.input
                        name="slug"
                        id="slug"
                        label="Slug"
                        :value="$product->slug"
                        required
                    />
                </div>

                <x-ui.input
                    name="short_description"
                    id="short_description"
                    label="Descrição Curta"
                    :value="$product->short_description"
                />

                @php $descError = $errors->first('description'); @endphp
                <div class="space-y-1.5">
                    <label for="description" class="block text-xs font-medium uppercase tracking-[0.12em] text-graphite">
                        Descrição Completa
                    </label>
                    <textarea
                        id="description"
                        name="description"
                        rows="4"
                        @if ($descError) aria-invalid="true" aria-describedby="description-error" @endif
                        class="block w-full rounded-[4px] border {{ $descError ? 'border-status-soldout bg-status-soldout-bg/40' : 'border-hairline hover:border-silver focus:border-ink' }} bg-surface px-3.5 py-2.5 text-base sm:text-sm text-ink focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                    >{{ old('description', $product->description) }}</textarea>
                    @if ($descError)
                        <p id="description-error" class="text-xs font-medium text-status-soldout" role="alert">{{ $descError }}</p>
                    @endif
                </div>

                <div class="flex flex-wrap items-end gap-6">
                    <div class="w-48">
                        <x-ui.input
                            name="base_price"
                            id="base_price"
                            label="Preço Base (R$)"
                            :value="$product->base_price"
                            inputmode="decimal"
                            required
                        />
                    </div>

                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm text-ink">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active)) class="h-4 w-4 rounded-[2px] border-hairline accent-[#141414]">
                        <span>Produto ativo</span>
                    </label>

                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm text-ink">
                        <input type="hidden" name="is_featured" value="0">
                        <input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $product->is_featured)) class="h-4 w-4 rounded-[2px] border-hairline accent-[#141414]">
                        <span>Produto em destaque</span>
                    </label>
                </div>

                <div class="border-t border-divider pt-5">
                    <x-ui.button type="submit" variant="primary" size="lg">
                        Salvar Produto
                    </x-ui.button>
                </div>
            </form>
        </x-admin.section-card>

        {{-- Seção 2: Imagens do Produto --}}
        <x-admin.section-card
            id="imagens-produto"
            eyebrow="Seção 2"
            title="Imagens do Produto"
            subtitle="Formatos aceitos: JPEG, PNG ou WebP · Tamanho máximo: {{ $maxImageMb }} MB · Dimensões entre {{ $minImageW }}×{{ $minImageW }} px e {{ $maxImageW }}×{{ $maxImageW }} px (proporção recomendada 4:5)."
        >
            <form
                method="POST"
                action="{{ route('admin.products.images.store', $product) }}"
                enctype="multipart/form-data"
                x-data="imageUploadPreview"
                class="mb-6 rounded-[4px] border border-hairline bg-linen/70 p-4 sm:p-5"
            >
                @csrf

                <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
                    <div class="space-y-3 lg:col-span-9">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label for="new-product-image" class="mb-1.5 block text-xs font-medium uppercase tracking-[0.12em] text-graphite">
                                    Arquivo de imagem *
                                </label>
                                <input
                                    id="new-product-image"
                                    x-ref="fileInput"
                                    type="file"
                                    name="image"
                                    accept="image/jpeg,image/png,image/webp"
                                    required
                                    @change="onFileChange($event)"
                                    class="block min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 py-2 text-sm text-ink file:mr-3 file:rounded-[4px] file:border-0 file:bg-ink file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-surface"
                                >
                            </div>

                            <x-ui.input
                                name="sort_order"
                                id="new-image-sort-order"
                                type="number"
                                label="Ordem"
                                min="0"
                                inputmode="numeric"
                                placeholder="0"
                            />
                        </div>

                        <div class="flex flex-wrap items-end gap-4">
                            <div class="min-w-[220px] flex-1">
                                <x-ui.input
                                    name="alt_text"
                                    id="new-image-alt"
                                    label="Texto alternativo (acessibilidade)"
                                    placeholder="Ex.: Anel em Prata 925 vista frontal"
                                />
                            </div>

                            <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-sm text-ink">
                                <input type="hidden" name="is_primary" value="0">
                                <input type="checkbox" name="is_primary" value="1" class="h-4 w-4 rounded-[2px] border-hairline accent-[#141414]">
                                <span>Definir como principal</span>
                            </label>

                            <x-ui.button type="submit" variant="primary">
                                Enviar Imagem
                            </x-ui.button>
                        </div>
                    </div>

                    {{-- Preview Local (UI-only via URL.createObjectURL) --}}
                    <div class="flex items-center justify-center lg:col-span-3">
                        <div class="w-28 overflow-hidden rounded-[4px] border border-hairline bg-surface p-2 text-center">
                            <template x-if="previewUrl">
                                <div class="space-y-1.5">
                                    <img :src="previewUrl" alt="Pré-visualização local" class="aspect-[4/5] w-full rounded-[2px] object-cover">
                                    <p class="truncate text-[10px] text-graphite" x-text="fileName"></p>
                                    <p class="price-tabular text-[10px] text-graphite" x-text="fileSize"></p>
                                    <button type="button" @click="clear($refs.fileInput)" class="text-[10px] font-medium uppercase tracking-[0.12em] text-status-soldout underline">
                                        Limpar
                                    </button>
                                </div>
                            </template>
                            <div x-show="!previewUrl" class="flex aspect-[4/5] flex-col items-center justify-center bg-linen px-2 text-[10px] uppercase tracking-[0.12em] text-graphite">
                                <span>Preview</span>
                                <span class="mt-1 text-silver">4:5</span>
                            </div>
                        </div>
                    </div>
                </div>
            </form>

            @if ($product->images->isEmpty())
                <x-admin.empty-state
                    title="Nenhuma imagem cadastrada."
                    description="Enquanto não houver fotografias, a loja exibirá o fallback editorial A.925."
                />
            @else
                <div class="space-y-3">
                    @foreach ($product->images as $image)
                        <div class="flex flex-col gap-4 rounded-[4px] border border-hairline bg-alabaster/60 p-4 lg:flex-row lg:items-center lg:justify-between">
                            <div class="flex items-center gap-4">
                                <img
                                    src="{{ $image->publicUrl() }}"
                                    alt="{{ $image->alt_text ?? $product->name }}"
                                    class="aspect-[4/5] w-16 shrink-0 rounded-[4px] border border-hairline bg-surface object-cover"
                                >
                                <div class="min-w-0 space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-ui.badge :variant="$image->is_primary ? 'dark' : 'neutral'">
                                            {{ $image->is_primary ? 'Imagem Principal' : 'Secundária' }}
                                        </x-ui.badge>
                                        <span class="price-tabular text-xs text-graphite">Ordem: {{ $image->sort_order }}</span>
                                    </div>
                                    <p class="truncate font-mono text-xs text-graphite">{{ $image->path }}</p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2.5">
                                <form method="POST" action="{{ route('admin.products.images.update', [$product, $image]) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <input type="text" name="alt_text" value="{{ $image->alt_text }}" aria-label="Texto alternativo" placeholder="Texto alt" class="min-h-[44px] w-36 rounded-[4px] border border-hairline bg-surface px-2.5 text-xs text-ink">
                                    <input type="number" name="sort_order" value="{{ $image->sort_order }}" aria-label="Ordem" min="0" class="price-tabular min-h-[44px] w-20 rounded-[4px] border border-hairline bg-surface px-2.5 text-xs text-ink">
                                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-label="Substituir imagem" class="max-w-[180px] text-xs text-graphite">
                                    <x-ui.button type="submit" variant="subtle" size="sm">
                                        Atualizar
                                    </x-ui.button>
                                </form>

                                @if (! $image->is_primary)
                                    <form method="POST" action="{{ route('admin.products.images.set-primary', [$product, $image]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" variant="secondary" size="sm">
                                            Tornar principal
                                        </x-ui.button>
                                    </form>
                                @endif

                                <form
                                    method="POST"
                                    action="{{ route('admin.products.images.destroy', [$product, $image]) }}"
                                    @submit.prevent="requestConfirm($event.target, {
                                        title: 'Remover imagem?',
                                        message: 'A imagem será removida da galeria deste produto.',
                                        actionLabel: 'Remover imagem',
                                        danger: true
                                    })"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="inline-flex min-h-[44px] items-center px-2 text-xs font-medium uppercase tracking-[0.14em] text-status-soldout underline">
                                        Remover
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-admin.section-card>

        {{-- Seção 3: Variações e Estoque Disponível --}}
        <x-admin.section-card
            id="variacoes-estoque"
            eyebrow="Seção 3"
            title="Variações, SKUs e Estoque Disponível"
            subtitle="O saldo exibido representa o estoque livre para venda (excluindo unidades reservadas em pedidos pendentes). Utilize sempre ajustes explícitos por entrada ou saída."
        >
            <form
                method="POST"
                action="{{ route('admin.products.variants.store', $product) }}"
                class="mb-6 rounded-[4px] border border-hairline bg-linen/70 p-4 sm:p-5"
            >
                @csrf
                <p class="mb-3 text-xs font-medium uppercase tracking-[0.16em] text-ink">Adicionar nova variação</p>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
                    <div class="lg:col-span-3">
                        <x-ui.input name="label" id="new-variant-label" label="Numeração / Variação" required placeholder="Ex.: Aro 16, 45cm" />
                    </div>
                    <div class="lg:col-span-3">
                        <x-ui.input name="sku" id="new-variant-sku" label="SKU" required placeholder="Ex.: AP-AN-16" />
                    </div>
                    <div class="lg:col-span-2">
                        <x-ui.input name="price_override" id="new-variant-price" label="Preço específico" inputmode="decimal" placeholder="Opcional" />
                    </div>
                    <div class="lg:col-span-2">
                        <x-ui.input name="stock_quantity" id="new-variant-stock" type="number" label="Estoque inicial" value="0" min="0" inputmode="numeric" />
                    </div>
                    <div class="flex items-end justify-between gap-2 lg:col-span-2">
                        <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-xs text-ink">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 rounded-[2px] border-hairline accent-[#141414]">
                            <span>Ativa</span>
                        </label>
                    </div>
                </div>
                <div class="mt-4">
                    <x-ui.button type="submit" variant="primary" size="sm">
                        Adicionar Variação
                    </x-ui.button>
                </div>
            </form>

            @if ($product->variants->isEmpty())
                <x-admin.empty-state
                    title="Nenhuma variação cadastrada."
                    description="Cadastre ao menos uma numeração ou variação com estoque para liberar a compra na loja."
                />
            @else
                <div class="space-y-4">
                    @foreach ($product->variants as $variant)
                        <div class="rounded-[4px] border border-hairline bg-surface p-4 sm:p-5">
                            <div class="flex flex-col gap-4 border-b border-divider/70 pb-4 lg:flex-row lg:items-center lg:justify-between">
                                <div class="space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-medium text-ink">{{ $variant->label }}</p>
                                        <span class="font-mono text-xs text-graphite">SKU: {{ $variant->sku }}</span>
                                        <x-admin.status-pill :trashed="$variant->trashed()" :active="$variant->is_active" />
                                    </div>
                                    <p class="text-xs text-graphite">
                                        Estoque disponível: <strong class="price-tabular text-ink">{{ $variant->stock_quantity }}</strong> unidade(s)
                                        · Preço efetivo: <strong class="price-tabular text-ink">R$ {{ number_format((float) ($variant->effective_price ?? $product->base_price), 2, ',', '.') }}</strong>
                                    </p>
                                </div>

                                @if ($variant->trashed())
                                    <form method="POST" action="{{ route('admin.products.variants.restore', [$product->id, $variant->id]) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="secondary" size="sm">
                                            Restaurar variação
                                        </x-ui.button>
                                    </form>
                                @else
                                    <div class="flex flex-wrap items-center gap-2.5">
                                        <form method="POST" action="{{ route('admin.products.variants.adjust-stock', [$product, $variant]) }}" class="flex flex-wrap items-center gap-2 rounded-[4px] border border-hairline bg-linen px-3 py-2">
                                            @csrf
                                            <select name="direction" aria-label="Tipo de ajuste de estoque" class="min-h-[40px] rounded-[4px] border border-hairline bg-surface px-2.5 text-xs font-medium text-ink">
                                                <option value="increment">+ Entrada</option>
                                                <option value="decrement">- Saída</option>
                                            </select>
                                            <input type="number" name="quantity" value="1" min="1" aria-label="Quantidade do ajuste" inputmode="numeric" class="price-tabular min-h-[40px] w-20 rounded-[4px] border border-hairline bg-surface px-2.5 text-center text-xs font-medium text-ink">
                                            <x-ui.button type="submit" variant="primary" size="sm">
                                                Ajustar Estoque
                                            </x-ui.button>
                                        </form>

                                        <form
                                            method="POST"
                                            action="{{ route('admin.products.variants.destroy', [$product, $variant]) }}"
                                            @submit.prevent="requestConfirm($event.target, {
                                                title: 'Mover variação para a lixeira?',
                                                message: 'A variação ficará indisponível para venda. O histórico de pedidos será preservado.',
                                                actionLabel: 'Mover para lixeira',
                                                danger: true
                                            })"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex min-h-[44px] items-center px-2 text-xs font-medium uppercase tracking-[0.14em] text-status-soldout underline">
                                                Excluir
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </div>

                            @if (! $variant->trashed())
                                <form method="POST" action="{{ route('admin.products.variants.update', [$product, $variant]) }}" class="mt-4 flex flex-wrap items-end gap-3">
                                    @csrf
                                    @method('PUT')
                                    <div class="min-w-[140px] flex-1">
                                        <label class="mb-1 block text-[10px] font-medium uppercase tracking-[0.14em] text-graphite">Numeração / Variação</label>
                                        <input type="text" name="label" value="{{ $variant->label }}" required class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3 text-sm text-ink">
                                    </div>
                                    <div class="min-w-[140px] flex-1">
                                        <label class="mb-1 block text-[10px] font-medium uppercase tracking-[0.14em] text-graphite">SKU</label>
                                        <input type="text" name="sku" value="{{ $variant->sku }}" required class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3 font-mono text-sm text-ink">
                                    </div>
                                    <div class="w-36">
                                        <label class="mb-1 block text-[10px] font-medium uppercase tracking-[0.14em] text-graphite">Preço override</label>
                                        <input type="text" name="price_override" value="{{ $variant->price_override }}" placeholder="Usa base" inputmode="decimal" class="price-tabular min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3 text-sm text-ink">
                                    </div>
                                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 px-1 text-xs text-ink">
                                        <input type="hidden" name="is_active" value="0">
                                        <input type="checkbox" name="is_active" value="1" @checked($variant->is_active) class="h-4 w-4 rounded-[2px] border-hairline accent-[#141414]">
                                        <span>Ativa</span>
                                    </label>
                                    <x-ui.button type="submit" variant="subtle" size="sm">
                                        Salvar Variação
                                    </x-ui.button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </x-admin.section-card>
    </div>
@endsection
