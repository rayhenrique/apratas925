@extends('layouts.auth')

@section('title', 'Entrar — A. Pratas 925')

@section('content')
    <h1 class="mb-4 text-lg font-medium">Entrar</h1>

    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="mb-1 block text-sm font-medium">E-mail</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <div>
            <label for="password" class="mb-1 block text-sm font-medium">Senha</label>
            <input id="password" name="password" type="password" required autocomplete="current-password"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <div class="flex items-center justify-between text-sm">
            <label class="inline-flex items-center gap-2">
                <input type="checkbox" name="remember" value="1" class="rounded border-[#E8E6E1]">
                <span>Lembrar de mim</span>
            </label>

            <a href="{{ route('password.request') }}" class="underline">Esqueci minha senha</a>
        </div>

        <button type="submit" class="w-full rounded bg-[#141414] px-4 py-2.5 text-sm font-medium text-white">
            Entrar
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-[#52525B]">
        Ainda não tem conta?
        <a href="{{ route('register') }}" class="font-medium text-[#141414] underline">Criar conta</a>
    </p>
@endsection
