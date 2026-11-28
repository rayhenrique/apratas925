<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'A. Pratas 925')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#FAFAFA] text-[#141414] antialiased">
    <header class="border-b border-[#E8E6E1] bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-4">
            <a href="{{ route('home') }}" class="text-lg font-semibold">A. Pratas 925</a>

            <form method="GET" action="{{ route('products.index') }}" class="flex gap-2">
                <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" placeholder="Buscar joias..."
                       class="rounded border border-[#E8E6E1] px-3 py-1.5 text-sm">
                <button type="submit" class="rounded bg-[#141414] px-3 py-1.5 text-sm text-white">Buscar</button>
            </form>

            <nav class="flex items-center gap-4 text-sm">
                <a href="{{ route('products.index') }}" class="underline">Catálogo</a>
                <a href="{{ route('cart.index') }}" class="underline">
                    Carrinho ({{ $cartSummary['items_count'] ?? 0 }})
                </a>
                @auth
                    <a href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('account.orders.index') }}" class="underline">
                        Minha Conta
                    </a>
                @else
                    <a href="{{ route('login') }}" class="underline">Entrar</a>
                @endauth
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-8">
        @if (session('status'))
            <div class="mb-4 rounded border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-4 rounded border border-red-200 bg-red-50 p-3 text-sm text-red-900">
                <ul class="list-disc pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
