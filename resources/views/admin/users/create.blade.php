@extends('layouts.admin')

@section('title', 'Novo Usuário — Administração A. Pratas 925')

@section('content')
    <x-admin.page-header
        eyebrow="Contas & Acesso"
        title="Novo Usuário"
        subtitle="Cadastre um cliente ou um novo administrador. Verificação de e-mail e aceites legais não são preenchidos artificialmente."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Usuários', 'href' => route('admin.users.index')],
            ['label' => 'Novo Usuário'],
        ]"
    />

    <x-admin.section-card title="Dados da Conta">
        <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-6">
            @csrf

            @include('admin.users._form')

            <div class="flex flex-col-reverse gap-3 border-t border-divider pt-5 sm:flex-row sm:items-center sm:justify-end">
                <x-ui.button :href="route('admin.users.index')" variant="ghost" size="md">
                    Cancelar
                </x-ui.button>
                <x-ui.button type="submit" variant="primary" size="md">
                    Cadastrar Usuário
                </x-ui.button>
            </div>
        </form>
    </x-admin.section-card>
@endsection
