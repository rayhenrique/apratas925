@extends('layouts.admin')

@section('title', 'Usuários — Administração A. Pratas 925')

@php
    $hasFilters = ($filters['q'] ?? '') !== ''
        || ($filters['role'] ?? '') !== ''
        || ($filters['ordenar'] ?? 'recent') !== 'recent';
@endphp

@section('content')
    <x-admin.page-header
        eyebrow="Contas & Acesso"
        title="Usuários"
        subtitle="Gerencie contas de clientes e administradores da loja com controle de perfil e segurança de sessão."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Usuários'],
        ]"
    >
        <x-slot:actions>
            <x-ui.button :href="route('admin.users.create')" variant="primary" size="sm">
                Novo Usuário
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-admin.metric-card
            label="Total de Usuários"
            :value="number_format($summary['total'], 0, ',', '.')"
            helper="Contas cadastradas no sistema"
        />
        <x-admin.metric-card
            label="Administradores"
            :value="number_format($summary['admins'], 0, ',', '.')"
            helper="Acesso completo ao painel /admin"
        />
        <x-admin.metric-card
            label="Clientes"
            :value="number_format($summary['customers'], 0, ',', '.')"
            helper="Contas da vitrine e Meus Pedidos"
        />
    </div>

    <x-admin.filter-bar
        :action="route('admin.users.index')"
        :reset-href="route('admin.users.index')"
        :has-filters="$hasFilters"
    >
        <div class="min-w-0 flex-1 sm:min-w-[220px]">
            <label for="user-filter-q" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                Buscar
            </label>
            <input
                id="user-filter-q"
                type="search"
                name="q"
                value="{{ $filters['q'] ?? '' }}"
                maxlength="120"
                enterkeyhint="search"
                placeholder="Nome, e-mail ou telefone..."
                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
            >
        </div>

        <div class="w-full sm:w-44">
            <label for="user-filter-role" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                Perfil
            </label>
            <select
                id="user-filter-role"
                name="role"
                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none"
            >
                <option value="">Todos os perfis</option>
                @foreach ($roles as $roleOption)
                    <option value="{{ $roleOption->value }}" @selected(($filters['role'] ?? '') === $roleOption->value)>
                        {{ $roleOption->label() }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="w-full sm:w-48">
            <label for="user-filter-sort" class="mb-1 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                Ordenar
            </label>
            <select
                id="user-filter-sort"
                name="ordenar"
                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3 text-base sm:text-sm text-ink focus:border-ink focus:outline-none"
            >
                <option value="recent" @selected(($filters['ordenar'] ?? 'recent') === 'recent')>Mais recentes</option>
                <option value="name_asc" @selected(($filters['ordenar'] ?? '') === 'name_asc')>Nome A-Z</option>
                <option value="orders_desc" @selected(($filters['ordenar'] ?? '') === 'orders_desc')>Mais pedidos</option>
            </select>
        </div>
    </x-admin.filter-bar>

    <x-admin.table-card>
        @if ($users->isEmpty())
            <x-admin.empty-state
                title="Nenhum usuário encontrado."
                description="Ajuste os filtros aplicados ou cadastre um novo usuário."
            >
                <x-ui.button :href="route('admin.users.create')" variant="primary" size="sm">
                    Novo Usuário
                </x-ui.button>
            </x-admin.empty-state>
        @else
            <table class="w-full min-w-[740px] text-left text-sm">
                <thead>
                    <tr class="border-b border-divider bg-linen/70 text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                        <th class="px-5 py-3">Usuário</th>
                        <th class="px-5 py-3">Telefone</th>
                        <th class="px-5 py-3">Perfil</th>
                        <th class="px-5 py-3">Pedidos</th>
                        <th class="px-5 py-3">Cadastro</th>
                        <th class="px-5 py-3 text-right">Ações</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-divider">
                    @foreach ($users as $listedUser)
                        <tr class="hover:bg-alabaster/70">
                            <td class="px-5 py-3.5 align-top">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a
                                        href="{{ route('admin.users.show', $listedUser) }}"
                                        class="font-medium text-ink underline decoration-transparent underline-offset-4 hover:decoration-ink break-words"
                                    >
                                        {{ $listedUser->name }}
                                    </a>
                                    @if (auth()->id() === $listedUser->id)
                                        <span class="inline-flex items-center rounded-[2px] border border-hairline bg-linen px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-[0.12em] text-graphite">
                                            Você
                                        </span>
                                    @endif
                                </div>
                                <p class="mt-0.5 text-xs text-graphite break-all">{{ $listedUser->email }}</p>
                            </td>
                            <td class="px-5 py-3.5 align-top text-xs text-graphite whitespace-nowrap">
                                {{ $listedUser->phone ?: '—' }}
                            </td>
                            <td class="px-5 py-3.5 align-top whitespace-nowrap">
                                @if ($listedUser->isAdmin())
                                    <span class="inline-flex items-center rounded-[2px] bg-ink px-2 py-0.5 text-[10px] font-medium uppercase tracking-[0.12em] text-surface">
                                        Administrador
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-[2px] border border-hairline bg-linen px-2 py-0.5 text-[10px] font-medium uppercase tracking-[0.12em] text-ink">
                                        Cliente
                                    </span>
                                @endif
                            </td>
                            <td class="price-tabular px-5 py-3.5 align-top text-graphite">
                                {{ $listedUser->orders_count }}
                            </td>
                            <td class="price-tabular px-5 py-3.5 align-top text-xs text-graphite whitespace-nowrap">
                                {{ $listedUser->created_at?->format('d/m/Y') ?? '—' }}
                            </td>
                            <td class="px-5 py-3.5 align-top text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <a
                                        href="{{ route('admin.users.show', $listedUser) }}"
                                        class="inline-flex min-h-[36px] items-center rounded-[4px] border border-hairline bg-surface px-3 text-xs font-medium text-ink hover:border-ink"
                                    >
                                        Detalhes
                                    </a>
                                    <a
                                        href="{{ route('admin.users.edit', $listedUser) }}"
                                        class="inline-flex min-h-[36px] items-center rounded-[4px] border border-ink bg-ink px-3 text-xs font-medium text-surface hover:bg-[#262626]"
                                    >
                                        Editar
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($users->hasPages())
                <div class="border-t border-divider px-5 py-4">
                    {{ $users->links() }}
                </div>
            @endif
        @endif
    </x-admin.table-card>
@endsection
