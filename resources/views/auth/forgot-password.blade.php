@extends('layouts.auth')

@section('title', 'Recuperar senha — A. Pratas 925')

@section('content')
    <header class="mb-6 space-y-1.5">
        <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
            Recuperação de Acesso
        </p>
        <h1 class="font-display text-2xl font-normal text-ink">
            Recuperar senha
        </h1>
        <p class="text-sm leading-relaxed text-graphite">
            Informe o e-mail cadastrado para receber o link de redefinição.
        </p>
    </header>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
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
        />

        <x-ui.button type="submit" variant="primary" size="lg" :full-width="true">
            Enviar link de redefinição
        </x-ui.button>
    </form>

    <p class="mt-6 border-t border-divider pt-5 text-center text-sm text-graphite">
        <a
            href="{{ route('login') }}"
            class="inline-flex min-h-[44px] items-center font-medium text-ink underline decoration-silver underline-offset-4 hover:decoration-ink"
        >
            Voltar para o login
        </a>
    </p>
@endsection
