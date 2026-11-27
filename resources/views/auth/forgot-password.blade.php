@extends('layouts.auth')

@section('title', 'Recuperar senha — A. Pratas 925')

@section('content')
    <h1 class="mb-2 text-lg font-medium">Recuperar senha</h1>
    <p class="mb-4 text-sm text-[#52525B]">
        Informe seu e-mail para receber o link de redefinição.
    </p>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="mb-1 block text-sm font-medium">E-mail</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <button type="submit" class="w-full rounded bg-[#141414] px-4 py-2.5 text-sm font-medium text-white">
            Enviar link de redefinição
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-[#52525B]">
        <a href="{{ route('login') }}" class="font-medium text-[#141414] underline">Voltar para o login</a>
    </p>
@endsection
