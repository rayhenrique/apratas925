@extends('layouts.admin')

@section('title', 'Novo Produto — Administração A. Pratas 925')

@section('content')
    <div class="mb-4 flex items-center justify-between">
        <h1 class="text-xl font-medium">Novo Produto</h1>
        <a href="{{ route('admin.products.index') }}" class="text-sm underline">Voltar</a>
    </div>

    <form method="POST" action="{{ route('admin.products.store') }}" class="space-y-4 rounded border border-[#E8E6E1] bg-white p-6 text-sm">
        @csrf

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="category_id" class="mb-1 block font-medium">Categoria</label>
                <select id="category_id" name="category_id" required class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
                    <option value="">Selecione...</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="material_purity" class="mb-1 block font-medium">Pureza do Material</label>
                <input id="material_purity" type="text" name="material_purity" value="{{ old('material_purity', '925') }}" required class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="name" class="mb-1 block font-medium">Nome</label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
            </div>

            <div>
                <label for="slug" class="mb-1 block font-medium">Slug (opcional)</label>
                <input id="slug" type="text" name="slug" value="{{ old('slug') }}" class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
            </div>
        </div>

        <div>
            <label for="short_description" class="mb-1 block font-medium">Descrição Curta</label>
            <input id="short_description" type="text" name="short_description" value="{{ old('short_description') }}" class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
        </div>

        <div>
            <label for="description" class="mb-1 block font-medium">Descrição Completa</label>
            <textarea id="description" name="description" rows="4" class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">{{ old('description') }}</textarea>
        </div>

        <div class="flex flex-wrap items-center gap-6">
            <div>
                <label for="base_price" class="mb-1 block font-medium">Preço Base (R$)</label>
                <input id="base_price" type="text" name="base_price" value="{{ old('base_price', '0.00') }}" required class="w-40 rounded border border-[#E8E6E1] px-3 py-1.5">
            </div>

            <label class="mt-4 inline-flex items-center gap-2">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))>
                <span>Produto ativo</span>
            </label>

            <label class="mt-4 inline-flex items-center gap-2">
                <input type="hidden" name="is_featured" value="0">
                <input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', false))>
                <span>Produto em destaque</span>
            </label>
        </div>

        <button type="submit" class="rounded bg-[#141414] px-4 py-2 text-white">Criar Produto</button>
    </form>
@endsection
