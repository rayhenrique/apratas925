@extends('layouts.admin')

@section('title', 'Editar Categoria — Administração A. Pratas 925')

@section('content')
    <x-admin.page-header
        eyebrow="Catálogo"
        title="Editar Categoria: {{ $category->name }}"
        subtitle="Produtos vinculados ativos: {{ $category->products_count }}."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Categorias', 'href' => route('admin.categories.index')],
            ['label' => $category->name],
        ]"
    >
        <x-slot:actions>
            <x-ui.button :href="route('admin.categories.index')" variant="secondary" size="sm">
                Voltar
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="max-w-3xl">
        <x-admin.section-card title="Dados da Categoria">
            <form method="POST" action="{{ route('admin.categories.update', $category) }}" enctype="multipart/form-data" class="space-y-5">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.input
                        name="name"
                        id="name"
                        label="Nome"
                        :value="$category->name"
                        required
                    />

                    <x-ui.input
                        name="slug"
                        id="slug"
                        label="Slug"
                        :value="$category->slug"
                        required
                    />
                </div>

                @php $descError = $errors->first('description'); @endphp
                <div class="space-y-1.5">
                    <label for="description" class="block text-xs font-medium uppercase tracking-[0.12em] text-graphite">
                        Descrição
                    </label>
                    <textarea
                        id="description"
                        name="description"
                        rows="3"
                        @if ($descError) aria-invalid="true" aria-describedby="description-error" @endif
                        class="block w-full rounded-[4px] border {{ $descError ? 'border-status-soldout bg-status-soldout-bg/40' : 'border-hairline hover:border-silver focus:border-ink' }} bg-surface px-3.5 py-2.5 text-base sm:text-sm text-ink focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                    >{{ old('description', $category->description) }}</textarea>
                    @if ($descError)
                        <p id="description-error" class="text-xs font-medium text-status-soldout" role="alert">{{ $descError }}</p>
                    @endif
                </div>

                @include('admin.categories._cover')

                <div class="flex flex-wrap items-end gap-6">
                    <div class="w-36">
                        <x-ui.input
                            name="sort_order"
                            id="sort_order"
                            type="number"
                            label="Ordem"
                            :value="$category->sort_order"
                            min="0"
                            inputmode="numeric"
                        />
                    </div>

                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm text-ink">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $category->is_active)) class="h-4 w-4 rounded-[2px] border-hairline accent-[#141414]">
                        <span>Categoria ativa na vitrine</span>
                    </label>
                </div>

                <div class="flex flex-wrap items-center gap-3 border-t border-divider pt-5">
                    <x-ui.button type="submit" variant="primary" size="lg">
                        Salvar Alterações
                    </x-ui.button>
                    <x-ui.button :href="route('admin.categories.index')" variant="secondary">
                        Cancelar
                    </x-ui.button>
                </div>
            </form>
        </x-admin.section-card>
    </div>
@endsection
