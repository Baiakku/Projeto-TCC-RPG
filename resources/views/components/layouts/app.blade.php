@props(['title' => 'Forjado em D20', 'perfil' => 'mestre'])

@php
    $mapaAccent = ['mestre' => 'ember', 'jogador' => 'gold', 'criador' => 'lore'];
    $accent = $mapaAccent[$perfil] ?? 'ember';

    $accents = [
        'ember' => ['rgb' => '192 68 26',  'dark' => '139 74 16',  'fg' => '242 232 213', 'light' => '232 120 70',  'spark' => ['#C9A84C', '#E8C97A', '#C0441A']],
        'gold'  => ['rgb' => '201 168 76', 'dark' => '122 96 32',  'fg' => '10 10 15',    'light' => '232 201 122','spark' => ['#C9A84C', '#E8C97A']],
        'lore'  => ['rgb' => '107 159 212','dark' => '47 76 107', 'fg' => '242 232 213', 'light' => '168 200 238','spark' => ['#6B9FD4', '#A9C6E8']],
    ];
    $a = $accents[$accent];
@endphp

<!DOCTYPE html>
<html lang="pt-BR" style="--accent: {{ $a['rgb'] }}; --accent-dark: {{ $a['dark'] }}; --accent-fg: {{ $a['fg'] }}; --accent-light: {{ $a['light'] }};">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
    {{--
        Aplica a classe .alto-contraste (ver resources/css/app.css e
        resources/js/alto-contraste.js) ANTES do <body> pintar, lendo direto
        do localStorage -- sem isso, toda navegação (esse app não usa
        wire:navigate, é recarregamento de página normal) mostraria 1 frame
        no tema normal antes de trocar pro alto contraste, um "flash" feio.
        Precisa ser um <script> comum (não type="module", não defer) bem no
        topo do <head> pra rodar de forma síncrona e bloqueante antes do
        primeiro paint.
    --}}
    <script>
        try {
            if (localStorage.getItem('altoContraste') === '1') {
                document.documentElement.classList.add('alto-contraste');
            }
        } catch (e) {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>

    <div class="bg-noise fixed inset-0 z-0 bg-ink
                bg-[radial-gradient(ellipse_60%_50%_at_0%_0%,rgb(var(--accent)/.18)_0%,transparent_60%),radial-gradient(ellipse_50%_40%_at_100%_80%,rgb(var(--accent)/.1)_0%,transparent_55%)]">
    </div>

    <x-brasas :count="16" :colors="$a['spark']" />

    {{--
        x-data aqui em cima cria o estado "sidebarOpen", compartilhado por todos os
        elementos dentro dessa div (o botão hamburguer, o overlay escuro e o próprio
        <aside> dentro do componente x-sidebar) — mesmo eles vindo de componentes Blade
        diferentes, no HTML final é tudo a mesma árvore, e o Alpine só olha pra árvore final.
    --}}
    <div class="relative z-[2] flex min-h-screen" x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false">

        {{-- overlay escuro atrás do menu, só em telas pequenas (md:hidden) --}}
        <div
            x-show="sidebarOpen"
            x-transition.opacity
            @click="sidebarOpen = false"
            class="fixed inset-0 z-30 bg-ink/70 md:hidden"
            style="display: none;"
        ></div>

        <x-sidebar :role="$perfil">
            {{ $nav }}
        </x-sidebar>

        <div class="flex min-w-0 flex-1 flex-col">
            {{-- barra superior só aparece abaixo do breakpoint md (telas pequenas) --}}
            <div class="flex items-center gap-3 border-b border-accent/15 bg-ink/90 px-4 py-3 backdrop-blur-md md:hidden">
                <button @click="sidebarOpen = true" class="text-accent" aria-label="Abrir menu">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <span class="bg-gradient-to-br from-gold-light to-gold bg-clip-text font-display text-sm text-transparent">
                    Forjado em D20
                </span>
            </div>

            <main class="flex-1 overflow-y-auto p-5 sm:p-9 [&>*]:animate-fade-up">
                {{ $slot }}
            </main>
        </div>
    </div>

    @livewireScripts
</body>
</html>
