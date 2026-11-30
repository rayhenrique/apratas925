@extends('layouts.admin')

@section('title', 'Novo Produto — Administração A. Pratas 925')

@php
    $categoryOptions = $categories->pluck('name', 'id')->all();
@endphp

@section('content')
    <x-admin.page-header
        eyebrow="Catálogo"
        title="Novo Produto"
        subtitle="Cadastre as informações, o preço base e as fotos da joia. Salve para cadastrar as variações."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Produtos', 'href' => route('admin.products.index')],
            ['label' => 'Novo Produto'],
        ]"
    >
        <x-slot:actions>
            <x-ui.button :href="route('admin.products.index')" variant="secondary" size="sm">
                Voltar
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <form method="POST" action="{{ route('admin.products.store') }}" enctype="multipart/form-data" class="max-w-4xl space-y-6">
        @csrf

        <x-admin.section-card eyebrow="Etapa 1" title="Informações do Produto">
            <div class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.select
                        name="category_id"
                        id="category_id"
                        label="Categoria"
                        :options="$categoryOptions"
                        placeholder="Selecione uma categoria"
                        required
                    />

                    <x-ui.input
                        name="material_purity"
                        id="material_purity"
                        label="Pureza do Material"
                        value="925"
                        required
                    />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.input
                        name="name"
                        id="name"
                        label="Nome do Produto"
                        required
                    />

                    <x-ui.input
                        name="slug"
                        id="slug"
                        label="Slug (opcional)"
                        hint="Gerado automaticamente se deixado em branco."
                    />
                </div>

                <x-ui.input
                    name="short_description"
                    id="short_description"
                    label="Descrição Curta"
                    placeholder="Resumo exibido logo abaixo do título na página do produto"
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
                    >{{ old('description') }}</textarea>
                    @if ($descError)
                        <p id="description-error" class="text-xs font-medium text-status-soldout" role="alert">{{ $descError }}</p>
                    @endif
                </div>
            </div>
        </x-admin.section-card>

        <x-admin.section-card eyebrow="Etapa 2" title="Preço Base e Visibilidade">
            <div class="flex flex-wrap items-end gap-6">
                <div class="w-48">
                    <x-ui.input
                        name="base_price"
                        id="base_price"
                        label="Preço Base (R$)"
                        value="0.00"
                        inputmode="decimal"
                        required
                        hint="Use ponto ou vírgula decimal (ex.: 149.90)."
                    />
                </div>

                <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm text-ink">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true)) class="h-4 w-4 rounded-[2px] border-hairline accent-[#141414]">
                    <span>Produto ativo</span>
                </label>

                <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm text-ink">
                    <input type="hidden" name="is_featured" value="0">
                    <input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', false)) class="h-4 w-4 rounded-[2px] border-hairline accent-[#141414]">
                    <span>Exibir em destaque na Home</span>
                </label>
            </div>

        </x-admin.section-card>

        <x-admin.section-card eyebrow="Etapa 3" title="Fotos do produto">
            @include('admin.products._image-upload')
        </x-admin.section-card>

        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button type="submit" variant="primary" size="lg">Criar Produto</x-ui.button>
            <x-ui.button :href="route('admin.products.index')" variant="secondary">Cancelar</x-ui.button>
        </div>
    </form>
@endsection
