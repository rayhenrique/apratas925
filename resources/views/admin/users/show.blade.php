@extends('layouts.admin')

@section('title', $managedUser->name.' — Usuários — Administração A. Pratas 925')

@php
    $isSelf = auth()->id() === $managedUser->id;
    $isLastAdmin = $managedUser->isAdmin() && $adminCount <= 1;
    $hasOrders = $managedUser->orders_count > 0;
    $canDelete = ! $isSelf && ! $isLastAdmin && ! $hasOrders;
@endphp

@section('content')
    <x-admin.page-header
        eyebrow="Detalhes da Conta"
        :title="$managedUser->name"
        :subtitle="$managedUser->email"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'href' => route('admin.dashboard')],
            ['label' => 'Usuários', 'href' => route('admin.users.index')],
            ['label' => $managedUser->name],
        ]"
    >
        <x-slot:actions>
            <x-ui.button :href="route('admin.users.edit', $managedUser)" variant="primary" size="sm">
                Editar Usuário
            </x-ui.button>
            <x-ui.button :href="route('admin.users.index')" variant="secondary" size="sm">
                Voltar à Lista
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <div class="space-y-6 lg:col-span-7">
            <x-admin.section-card title="Informações Cadastrais">
                <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Nome</dt>
                        <dd class="mt-1 font-medium text-ink break-words">{{ $managedUser->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Perfil</dt>
                        <dd class="mt-1">
                            @if ($managedUser->isAdmin())
                                <span class="inline-flex items-center rounded-[2px] bg-ink px-2 py-0.5 text-[10px] font-medium uppercase tracking-[0.12em] text-surface">
                                    Administrador
                                </span>
                            @else
                                <span class="inline-flex items-center rounded-[2px] border border-hairline bg-linen px-2 py-0.5 text-[10px] font-medium uppercase tracking-[0.12em] text-ink">
                                    Cliente
                                </span>
                            @endif
                            @if ($isSelf)
                                <span class="ml-1.5 inline-flex items-center rounded-[2px] border border-hairline bg-alabaster px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-[0.12em] text-graphite">
                                    Sua conta
                                </span>
                            @endif
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">E-mail</dt>
                        <dd class="mt-1 text-ink break-all">{{ $managedUser->email }}</dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Telefone</dt>
                        <dd class="mt-1 text-ink">{{ $managedUser->phone ?: 'Não informado' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">E-mail verificado</dt>
                        <dd class="mt-1 text-graphite">
                            {{ $managedUser->email_verified_at?->format('d/m/Y H:i') ?? 'Não verificado' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Cadastrado em</dt>
                        <dd class="price-tabular mt-1 text-graphite">
                            {{ $managedUser->created_at?->format('d/m/Y H:i') ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Aceite de Termos</dt>
                        <dd class="mt-1 text-graphite">
                            {{ $managedUser->terms_accepted_at?->format('d/m/Y H:i') ?? 'Não registrado' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">Ciência de Privacidade</dt>
                        <dd class="mt-1 text-graphite">
                            {{ $managedUser->privacy_acknowledged_at?->format('d/m/Y H:i') ?? 'Não registrado' }}
                        </dd>
                    </div>
                </dl>
            </x-admin.section-card>

            <x-admin.section-card
                title="Pedidos Vinculados"
                :subtitle="$managedUser->orders_count.' '.($managedUser->orders_count === 1 ? 'pedido registrado' : 'pedidos registrados')"
            >
                @if ($recentOrders->isEmpty())
                    <p class="text-sm text-graphite">Nenhum pedido vinculado a esta conta.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[460px] text-left text-sm">
                            <thead>
                                <tr class="border-b border-divider text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                                    <th class="py-2 pr-4">Código</th>
                                    <th class="py-2 pr-4">Status</th>
                                    <th class="py-2 pr-4">Total</th>
                                    <th class="py-2 text-right">Data</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-divider">
                                @foreach ($recentOrders as $order)
                                    <tr>
                                        <td class="py-2.5 pr-4 font-mono text-xs">
                                            <a
                                                href="{{ route('admin.orders.show', $order) }}"
                                                class="font-medium text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
                                            >
                                                {{ $order->order_number }}
                                            </a>
                                        </td>
                                        <td class="py-2.5 pr-4">
                                            <x-admin.status-pill :status="$order->status" />
                                        </td>
                                        <td class="price-tabular py-2.5 pr-4 text-ink">
                                            R$ {{ number_format((float) $order->total_amount, 2, ',', '.') }}
                                        </td>
                                        <td class="price-tabular py-2.5 text-right text-xs text-graphite">
                                            {{ $order->created_at?->format('d/m/Y') }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-admin.section-card>
        </div>

        <div class="space-y-6 lg:col-span-5">
            <x-admin.section-card
                eyebrow="Zona de Risco"
                title="Exclusão de Usuário"
                subtitle="A exclusão é definitiva e remove sessões e tokens de recuperação vinculados."
            >
                @if ($canDelete)
                    <form
                        method="POST"
                        action="{{ route('admin.users.destroy', $managedUser) }}"
                        @submit.prevent="requestConfirm($el, {
                            title: 'Excluir usuário permanentemente',
                            message: @js('Deseja excluir definitivamente a conta de '.$managedUser->name.' ('.$managedUser->email.')? Esta ação não pode ser desfeita.'),
                            actionLabel: 'Sim, excluir usuário',
                            danger: true
                        })"
                        class="space-y-4"
                    >
                        @csrf
                        @method('DELETE')

                        <div>
                            <label for="delete-current-password" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                                Confirme sua senha atual de administrador <span class="text-status-soldout">*</span>
                            </label>
                            <input
                                id="delete-current-password"
                                type="password"
                                name="current_password"
                                required
                                autocomplete="current-password"
                                placeholder="Sua senha atual"
                                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3.5 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
                            >
                            @error('current_password')
                                <p class="mt-1 text-xs text-status-soldout">{{ $message }}</p>
                            @enderror
                        </div>

                        <button
                            type="submit"
                            class="editorial-press inline-flex min-h-[44px] w-full items-center justify-center rounded-[4px] border border-status-soldout bg-status-soldout px-4 py-2.5 text-xs font-medium uppercase tracking-[0.14em] text-surface transition-opacity hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-status-soldout"
                        >
                            Excluir Usuário
                        </button>
                    </form>
                @else
                    <div class="rounded-[4px] border border-hairline bg-linen/70 p-4 text-xs leading-relaxed text-graphite">
                        <p class="font-medium uppercase tracking-[0.12em] text-ink">Exclusão indisponível</p>
                        <p class="mt-1.5">
                            @if ($isSelf)
                                Por segurança, você não pode excluir a própria conta administrativa enquanto estiver conectado nela.
                            @elseif ($isLastAdmin)
                                Esta é a única conta administrativa ativa do sistema. Cadastre outro administrador antes de removê-la.
                            @elseif ($hasOrders)
                                Esta conta possui {{ $managedUser->orders_count }} {{ $managedUser->orders_count === 1 ? 'pedido vinculado' : 'pedidos vinculados' }} e não pode ser excluída para preservar o histórico fiscal e comercial da loja.
                            @endif
                        </p>
                    </div>
                @endif
            </x-admin.section-card>
        </div>
    </div>
@endsection
