@extends('layouts.auth')

@section('title', 'Redefinir senha — A. Pratas 925')

@section('content')
    <header class="mb-6 space-y-1.5">
        <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-graphite">
            Nova Senha
        </p>
        <h1 class="font-display text-2xl font-normal text-ink">
            Redefinir senha
        </h1>
        <p class="text-sm text-graphite">
            Defina uma nova senha segura para acessar sua conta.
        </p>
    </header>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-4">
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <x-ui.input
            name="email"
            id="email"
            type="email"
            label="E-mail"
            :value="$email"
            required
            autofocus
            autocomplete="email"
            inputmode="email"
        />

        <x-ui.input
            name="password"
            id="password"
            type="password"
            label="Nova senha"
            hint="Mínimo de 8 caracteres com letras e números."
            required
            autocomplete="new-password"
        />

        <x-ui.input
            name="password_confirmation"
            id="password_confirmation"
            type="password"
            label="Confirmar nova senha"
            required
            autocomplete="new-password"
        />

        <x-ui.button type="submit" variant="primary" size="lg" :full-width="true">
            Redefinir senha
        </x-ui.button>
    </form>
@endsection
