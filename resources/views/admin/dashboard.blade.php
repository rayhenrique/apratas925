<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Painel Administrativo — A. Pratas 925</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#FAFAFA] text-[#141414] antialiased">
    <main class="mx-auto max-w-4xl px-4 py-10">
        <div class="flex items-center justify-between rounded border border-[#E8E6E1] bg-white p-6">
            <div>
                <h1 class="text-xl font-medium">Painel Administrativo</h1>
                <p class="text-sm text-[#52525B]">Conectado como {{ $user->name }} ({{ $user->role->label() }})</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="rounded border border-[#E8E6E1] px-3 py-1.5 text-sm">
                    Sair
                </button>
            </form>
        </div>
    </main>
</body>
</html>
