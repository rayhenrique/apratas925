@extends('layouts.auth')

@section('title', 'Redefinir senha — A. Pratas 925')

@section('content')
    <h1 class="mb-4 text-lg font-medium">Redefinir senha</h1>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-4">
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <label for="email" class="mb-1 block text-sm font-medium">E-mail</label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autofocus autocomplete="email"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <div>
            <label for="password" class="mb-1 block text-sm font-medium">Nova senha</label>
            <input id="password" name="password" type="password" required autocomplete="new-password"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <div>
            <label for="password_confirmation" class="mb-1 block text-sm font-medium">Confirmar nova senha</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                   class="w-full rounded border border-[#E8E6E1] px-3 py-2 text-sm">
        </div>

        <button type="submit" class="w-full rounded bg-[#141414] px-4 py-2.5 text-sm font-medium text-white">
            Redefinir senha
        </button>
    </form>
@endsection
