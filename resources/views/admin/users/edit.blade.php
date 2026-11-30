@extends('layouts.admin')

@section('title', 'Editar Usuário — Administração A. Pratas 925')

@section('content')
    <x-admin.page-header
        eyebrow="Contas & Acesso"
        title="Editar Usuário"
        :subtitle="$managedUser->name.' · '.$managedUser->email"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Usuários', 'href' => route('admin.users.index')],
            ['label' => $managedUser->name, 'href' => route('admin.users.show', $managedUser)],
            ['label' => 'Editar'],
        ]"
    >
        <x-slot:actions>
            <x-ui.button :href="route('admin.users.show', $managedUser)" variant="secondary" size="sm">
                Ver Detalhes
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.section-card title="Dados e Permissões">
        <form method="POST" action="{{ route('admin.users.update', $managedUser) }}" class="space-y-6">
            @csrf
            @method('PUT')

            @include('admin.users._form', ['managedUser' => $managedUser])

            <div class="flex flex-col-reverse gap-3 border-t border-divider pt-5 sm:flex-row sm:items-center sm:justify-end">
                <x-ui.button :href="route('admin.users.show', $managedUser)" variant="ghost" size="md">
                    Cancelar
                </x-ui.button>
                <x-ui.button type="submit" variant="primary" size="md">
                    Salvar Alterações
                </x-ui.button>
            </div>
        </form>
    </x-admin.section-card>
@endsection
