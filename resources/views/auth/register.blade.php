@extends('layouts.auth')

@section('title', 'Cadastro — A. Pratas 925')

@section('content')
    <h1 class="mb-4 text-lg font-medium">Criar conta</h1>

    <form method="POST" action="{{ route('register.store') }}" class="space-y-4">
        @csrf

        <div>
            <label for="name" class="mb-1 block text-sm font-medium">Nome completo</label>
            <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus autocomplete="name"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <div>
            <label for="email" class="mb-1 block text-sm font-medium">E-mail</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <div>
            <label for="phone" class="mb-1 block text-sm font-medium">WhatsApp / Telefone (opcional)</label>
            <input id="phone" name="phone" type="text" value="{{ old('phone') }}" autocomplete="tel"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <div>
            <label for="password" class="mb-1 block text-sm font-medium">Senha</label>
            <input id="password" name="password" type="password" required autocomplete="new-password"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <div>
            <label for="password_confirmation" class="mb-1 block text-sm font-medium">Confirmar senha</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <button type="submit" class="w-full rounded bg-[#141414] px-4 py-2.5 text-sm font-medium text-white">
            Cadastrar
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-[#52525B]">
        Já possui conta?
        <a href="{{ route('login') }}" class="font-medium text-[#141414] underline">Entrar</a>
    </p>
@endsection
