<!DOCTYPE html>
<html lang="pt-BR" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Painel') — {{ config('app.name', 'Barbearia Hub') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-ink-950 text-zinc-100">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-gold-400 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-ink-950">
        Pular para o conteúdo
    </a>

    <div data-sidebar-overlay class="fixed inset-0 z-30 hidden bg-black/60 lg:hidden"></div>

    <aside data-sidebar class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-ink-800 bg-ink-900 transition-transform duration-200 lg:translate-x-0">
        <div class="flex h-16 items-center gap-3 border-b border-ink-800 px-5">
            <x-logo class="h-8 w-8 text-gold-400" />
            <div class="leading-tight">
                <p class="text-sm font-semibold tracking-wide text-white">Barbearia Hub</p>
                <p class="text-[11px] uppercase tracking-widest text-gold-400/80">Gestão</p>
            </div>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4" aria-label="Navegação principal">
            <p class="px-2 pb-1 text-[11px] font-semibold uppercase tracking-widest text-zinc-500">Principal</p>

            <a href="{{ route('dashboard') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('dashboard') ? 'bg-gold-400/10 text-gold-300' : 'text-zinc-300 hover:bg-ink-800 hover:text-white' }}"
               @if (request()->routeIs('dashboard')) aria-current="page" @endif>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <path d="M4 13h6V4H4v9Zm0 7h6v-5H4v5Zm10 0h6v-9h-6v9Zm0-16v5h6V4h-6Z" />
                </svg>
                Dashboard
            </a>

            <p class="px-2 pt-5 pb-1 text-[11px] font-semibold uppercase tracking-widest text-zinc-500">Operação</p>

            <a href="{{ route('appointments.index') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('appointments.*') ? 'bg-gold-400/10 text-gold-300' : 'text-zinc-300 hover:bg-ink-800 hover:text-white' }}"
               @if (request()->routeIs('appointments.*')) aria-current="page" @endif>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <path d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Z" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                Agenda
            </a>

            <a href="{{ route('customers.index') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('customers.*') ? 'bg-gold-400/10 text-gold-300' : 'text-zinc-300 hover:bg-ink-800 hover:text-white' }}"
               @if (request()->routeIs('customers.*')) aria-current="page" @endif>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <path d="M16 19v-1a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v1m6-9a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm10 9v-1a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                Clientes
            </a>

            <a href="{{ route('barbers.index') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('barbers.*') ? 'bg-gold-400/10 text-gold-300' : 'text-zinc-300 hover:bg-ink-800 hover:text-white' }}"
               @if (request()->routeIs('barbers.*')) aria-current="page" @endif>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <path d="M12 3v18m-6-9h12M6 6l12 12M18 6 6 18" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                Barbeiros
            </a>

            <a href="{{ route('services.index') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('services.*') ? 'bg-gold-400/10 text-gold-300' : 'text-zinc-300 hover:bg-ink-800 hover:text-white' }}"
               @if (request()->routeIs('services.*')) aria-current="page" @endif>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <path d="M4 7h16M4 12h16M4 17h10" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                Serviços
            </a>

            @if (isset($activeRole) && ($activeRole?->canManageOperations() || $activeRole === \App\Enums\CompanyRole::Barber))
                <a href="{{ route('cash.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('cash.*') ? 'bg-gold-400/10 text-gold-300' : 'text-zinc-300 hover:bg-ink-800 hover:text-white' }}"
                   @if (request()->routeIs('cash.*')) aria-current="page" @endif>
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path d="M3 10h18M7 15h2m4 0h4M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    Caixa
                </a>
            @endif

            @if (isset($activeRole) && ($activeRole?->canManageOperations() || $activeRole === \App\Enums\CompanyRole::Barber))
                <a href="{{ route('commissions.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('commissions.*') ? 'bg-gold-400/10 text-gold-300' : 'text-zinc-300 hover:bg-ink-800 hover:text-white' }}"
                   @if (request()->routeIs('commissions.*')) aria-current="page" @endif>
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path d="M12 3v18M8 7h6a3 3 0 0 1 0 6h-4a3 3 0 0 0 0 6h6" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    Comissões
                </a>
            @endif

            @if (isset($activeRole) && ($activeRole?->canManageOperations() || $activeRole === \App\Enums\CompanyRole::Barber))
                <a href="{{ route('reports.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('reports.*') ? 'bg-gold-400/10 text-gold-300' : 'text-zinc-300 hover:bg-ink-800 hover:text-white' }}"
                   @if (request()->routeIs('reports.*')) aria-current="page" @endif>
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path d="M5 20V10m7 10V4m7 16v-7" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    Relatórios
                </a>
            @endif

            <p class="px-2 pt-5 pb-1 text-[11px] font-semibold uppercase tracking-widest text-zinc-500">Empresa</p>

            <span class="flex cursor-not-allowed items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm text-zinc-500" aria-disabled="true">
                <span class="flex items-center gap-3">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm7.4-3a7.4 7.4 0 0 0-.1-1.2l2-1.5-2-3.4-2.3.9a7.6 7.6 0 0 0-2-1.2L14.6 3h-4l-.4 2.6a7.6 7.6 0 0 0-2 1.2l-2.3-.9-2 3.4 2 1.5a7.4 7.4 0 0 0 0 2.4l-2 1.5 2 3.4 2.3-.9a7.6 7.6 0 0 0 2 1.2l.4 2.6h4l.4-2.6a7.6 7.6 0 0 0 2-1.2l2.3.9 2-3.4-2-1.5c.06-.4.1-.8.1-1.2Z" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    Configurações
                </span>
                <span class="rounded-full border border-ink-700 px-1.5 py-0.5 text-[10px] uppercase tracking-wide text-zinc-500">Em breve</span>
            </span>
        </nav>

        <div class="border-t border-ink-800 p-4">
            <p class="text-xs text-zinc-500">Barbearia Hub</p>
            <p class="text-[11px] text-zinc-600">Versão inicial · SaaS multiempresa</p>
        </div>
    </aside>

    <div class="flex min-h-screen flex-col lg:pl-64">
        <header class="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-ink-800 bg-ink-950/90 px-4 backdrop-blur sm:px-6">
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" data-sidebar-toggle class="rounded-lg p-2 text-zinc-300 hover:bg-ink-800 hover:text-white lg:hidden" aria-label="Abrir menu de navegação">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round" />
                    </svg>
                </button>
                <div class="min-w-0">
                    <h1 class="truncate text-base font-semibold text-white sm:text-lg">@yield('title', 'Painel')</h1>
                    @hasSection('subtitle')
                        <p class="truncate text-xs text-zinc-400">@yield('subtitle')</p>
                    @endif
                </div>
            </div>

            <div class="flex items-center gap-2 sm:gap-3">
                @if (isset($userCompanies) && $userCompanies->count() > 1)
                    <details class="relative">
                        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-lg border border-ink-700 bg-ink-900 px-3 py-1.5 text-xs font-medium text-zinc-200 hover:border-gold-400/40">
                            <span class="hidden max-w-32 truncate sm:inline">{{ $activeCompany?->name }}</span>
                            <span class="sm:hidden">Empresa</span>
                            <svg class="h-3.5 w-3.5 text-zinc-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </summary>
                        <div class="absolute right-0 z-30 mt-2 w-64 rounded-lg border border-ink-700 bg-ink-900 p-1.5 shadow-xl">
                            @foreach ($userCompanies as $companyOption)
                                <form method="POST" action="{{ route('companies.switch', $companyOption) }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center justify-between gap-2 rounded-md px-2.5 py-2 text-left text-sm text-zinc-300 hover:bg-ink-800 hover:text-white {{ $activeCompany?->is($companyOption) ? 'bg-gold-400/10 text-gold-300' : '' }}">
                                        <span class="truncate">{{ $companyOption->name }}</span>
                                        @if ($activeCompany?->is($companyOption))
                                            <span class="text-[10px] uppercase tracking-wide">Ativa</span>
                                        @endif
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    </details>
                @elseif ($activeCompany)
                    <span class="hidden max-w-40 truncate rounded-lg border border-ink-700 bg-ink-900 px-3 py-1.5 text-xs font-medium text-zinc-200 sm:inline-flex">{{ $activeCompany->name }}</span>
                @endif

                <div class="hidden text-right sm:block">
                    <p class="max-w-40 truncate text-sm font-medium text-zinc-100">{{ auth()->user()->name }}</p>
                    @if (isset($activeRole) && $activeRole)
                        <p class="text-[11px] text-gold-400/90">{{ $activeRole->label() }}</p>
                    @endif
                </div>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-lg border border-ink-700 bg-ink-900 px-3 py-1.5 text-xs font-medium text-zinc-300 transition hover:border-red-500/40 hover:text-red-300">
                        Sair
                    </button>
                </form>
            </div>
        </header>

        <main id="conteudo" class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-6">
                    <x-alert type="success">{{ session('status') }}</x-alert>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</body>
</html>
