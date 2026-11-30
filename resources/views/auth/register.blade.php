@extends('layouts.auth')

@section('title', 'Criar conta — A. Pratas 925')

@section('content')
    <header class="mb-6 space-y-1.5">
        <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
            Nova Conta
        </p>
        <h1 class="font-display text-2xl font-normal text-ink">
            Criar conta
        </h1>
        <p class="text-sm text-graphite">
            Salve seus pedidos e acompanhe entregas em um só lugar.
        </p>
    </header>

    <form method="POST" action="{{ route('register.store') }}" class="space-y-4">
        @csrf

        <x-ui.input
            name="name"
            id="name"
            type="text"
            label="Nome completo"
            required
            autofocus
            autocomplete="name"
        />

        <x-ui.input
            name="email"
            id="email"
            type="email"
            label="E-mail"
            required
            autocomplete="email"
            inputmode="email"
        />

        <div x-data="phoneFieldMask(@js((string) old('phone', '')))">
            <x-ui.input
                name="phone"
                id="phone"
                type="tel"
                label="WhatsApp / Telefone (opcional)"
                ::value="phone"
                @input="handlePhoneInput($event)"
                @keydown="handlePhoneKeydown($event)"
                maxlength="16"
                autocomplete="tel"
                inputmode="tel"
                placeholder="(11) 98888-7777"
            />
        </div>

        <x-ui.input
            name="password"
            id="password"
            type="password"
            label="Senha"
            hint="Mínimo de 8 caracteres com letras e números."
            required
            autocomplete="new-password"
        />

        <x-ui.input
            name="password_confirmation"
            id="password_confirmation"
            type="password"
            label="Confirmar senha"
            required
            autocomplete="new-password"
        />

        <x-legal.acceptance />
        <x-ui.button type="submit" variant="primary" size="lg" :full-width="true" data-cookie-priority>
            Cadastrar
        </x-ui.button>
    </form>

    <p class="mt-6 border-t border-divider pt-5 text-center text-sm text-graphite">
        Já possui conta?
        <a
            href="{{ route('login') }}"
            class="inline-flex min-h-[44px] items-center font-medium text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
        >
            Entrar
        </a>
    </p>
@endsection
