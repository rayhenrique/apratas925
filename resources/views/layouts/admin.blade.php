<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title', 'Administração — A. Pratas 925')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#FAFAFA] text-[#141414] antialiased">
    <header class="border-b border-[#E8E6E1] bg-white">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-4">
            <div class="flex items-center gap-4">
                <a href="{{ route('admin.dashboard') }}" class="text-base font-semibold">Admin · A. Pratas 925</a>
                <nav class="flex flex-wrap items-center gap-3 text-sm">
                    <a href="{{ route('admin.dashboard') }}" class="underline">Dashboard</a>
                    <a href="{{ route('admin.categories.index') }}" class="underline">Categorias</a>
                    <a href="{{ route('admin.products.index') }}" class="underline">Produtos</a>
                    <a href="{{ route('admin.variants.index') }}" class="underline">Variações &amp; Estoque</a>
                    <a href="{{ route('admin.orders.index') }}" class="underline">Pedidos</a>
                    <a href="{{ route('admin.settings.edit') }}" class="underline">Configurações</a>
                </nav>
            </div>

            <div class="flex items-center gap-3 text-sm">
                <a href="{{ route('home') }}" class="underline">Ver loja</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded border border-[#E8E6E1] px-3 py-1 text-sm">
                        Sair
                    </button>
                </form>
            </div>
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
