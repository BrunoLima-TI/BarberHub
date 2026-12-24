<!DOCTYPE html>
<html lang="pt-BR" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Acesso') — {{ config('app.name', 'Barbearia Hub') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-ink-950 text-zinc-100">
    <div class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden px-4 py-10">
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top,_rgba(212,175,55,0.12),_transparent_55%)]" aria-hidden="true"></div>

        <div class="relative w-full max-w-md">
            <div class="mb-8 flex flex-col items-center text-center">
                <x-logo class="h-12 w-12 text-gold-400" />
                <h1 class="mt-4 text-2xl font-semibold tracking-tight text-white">Barbearia Hub</h1>
                <p class="mt-1 text-sm text-zinc-400">Gestão profissional para sua barbearia</p>
            </div>

            <div class="rounded-2xl border border-ink-700 bg-ink-900/90 p-6 shadow-2xl shadow-black/40 backdrop-blur sm:p-8">
                @yield('content')
            </div>

            <p class="mt-6 text-center text-xs text-zinc-500">Barbearia Hub · SaaS multiempresa</p>
        </div>
    </div>
</body>
</html>
