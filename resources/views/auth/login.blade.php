@extends('layouts.auth')

@section('title', 'Entrar — A. Pratas 925')

@section('content')
    <header class="mb-6 space-y-1.5">
        <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
            Acesso à Conta
        </p>
        <h1 class="font-display text-2xl font-normal text-ink">
            Entrar
        </h1>
        <p class="text-sm text-graphite">
            Consulte o histórico e o acompanhamento dos seus pedidos.
        </p>
    </header>

    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf

        <x-ui.input
            name="email"
            id="email"
            type="email"
            label="E-mail"
            required
            autofocus
            autocomplete="email"
            inputmode="email"
            placeholder="voce@exemplo.com"
        />

        <x-ui.input
            name="password"
            id="password"
            type="password"
            label="Senha"
            required
            autocomplete="current-password"
        />

        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <label for="remember" class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-graphite">
                <input
                    id="remember"
                    type="checkbox"
                    name="remember"
                    value="1"
                    class="h-4 w-4 rounded-[2px] border-hairline accent-[#141414]"
                >
                <span>Lembrar de mim</span>
            </label>

            <a
                href="{{ route('password.request') }}"
                class="inline-flex min-h-[44px] items-center text-xs font-medium uppercase tracking-[0.12em] text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
            >
                Esqueci minha senha
            </a>
        </div>

        <x-ui.button type="submit" variant="primary" size="lg" :full-width="true" data-cookie-priority>
            Entrar
        </x-ui.button>
    </form>

    <p class="mt-6 border-t border-divider pt-5 text-center text-sm text-graphite">
        Ainda não tem conta?
        <a
            href="{{ route('register') }}"
            class="inline-flex min-h-[44px] items-center font-medium text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
        >
            Criar conta
        </a>
    </p>
@endsection
