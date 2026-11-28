@extends('layouts.admin')

@section('title', 'Nova Categoria — Administração A. Pratas 925')

@section('content')
    <div class="mb-4 flex items-center justify-between">
        <h1 class="text-xl font-medium">Nova Categoria</h1>
        <a href="{{ route('admin.categories.index') }}" class="text-sm underline">Voltar</a>
    </div>

    <form method="POST" action="{{ route('admin.categories.store') }}" class="space-y-4 rounded border border-[#E8E6E1] bg-white p-6 text-sm">
        @csrf

        <div>
            <label for="name" class="mb-1 block font-medium">Nome</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
        </div>

        <div>
            <label for="slug" class="mb-1 block font-medium">Slug (opcional — gerado automaticamente se vazio)</label>
            <input id="slug" type="text" name="slug" value="{{ old('slug') }}" class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
        </div>

        <div>
            <label for="description" class="mb-1 block font-medium">Descrição</label>
            <textarea id="description" name="description" rows="3" class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">{{ old('description') }}</textarea>
        </div>

        <div class="flex flex-wrap items-center gap-6">
            <div>
                <label for="sort_order" class="mb-1 block font-medium">Ordem</label>
                <input id="sort_order" type="number" name="sort_order" value="{{ old('sort_order', 0) }}" min="0" class="w-28 rounded border border-[#E8E6E1] px-3 py-1.5">
            </div>

            <label class="mt-4 inline-flex items-center gap-2">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))>
                <span>Categoria ativa</span>
            </label>
        </div>

        <button type="submit" class="rounded bg-[#141414] px-4 py-2 text-white">Criar Categoria</button>
    </form>
@endsection
