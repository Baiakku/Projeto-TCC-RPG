{{-- resources/views/components/sidebar.blade.php --}}
@props(['role' => 'mestre'])

@php
    $icones = [
        'mestre'  => '⚔',
        'jogador' => '🛡',
        'criador' => '✦',
    ];
    $labels = [
        'mestre'  => 'Painel do Mestre',
        'jogador' => 'Painel do Jogador',
        'criador' => 'Painel do Criador',
    ];
@endphp

{{--
    Mobile (padrão): position fixed, fora do fluxo, começa deslocada pra fora da tela
    (-translate-x-full) e o Alpine alterna pra translate-x-0 quando sidebarOpen = true.

    md: (telas >= 768px): sticky, sempre visível, translate-x-0 fixo — o estado do
    Alpine deixa de importar porque "md:translate-x-0" vem depois no CSS gerado pelo
    Tailwind (regra do mobile-first: variantes com prefixo de breakpoint são colocadas
    no fim da folha de estilo de propósito, exatamente para poderem sobrescrever a
    classe "solta" sem precisar de !important).

    x-cloak: sem isso, no mobile o <aside> pinta visível (sem NENHUM translate ainda
    aplicado, já que ":class" só existe depois do Alpine montar) e só depois de montado
    é que ganha "-translate-x-full" -- com a transition-transform de 300ms, isso
    aparece pro usuário como a sidebar "aparecendo e se escondendo" sozinha a cada
    carregamento de página. x-cloak + a regra global [x-cloak] (resources/css/app.css)
    mantém o elemento com display:none até o Alpine terminar de montar e já aplicar o
    :class certo, então o primeiro frame visível já nasce na posição correta.
--}}
<aside
    x-cloak
    class="fixed inset-y-0 left-0 z-40 flex h-screen w-[240px] flex-shrink-0 flex-col
           border-r border-accent/20 bg-ink/95 py-7 backdrop-blur-md
           transition-transform duration-300 ease-out
           md:sticky md:top-0 md:z-auto md:w-[220px] md:translate-x-0 md:bg-ink/85"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
>
    {{-- botão de fechar, só existe visualmente em mobile --}}
    <button
        @click="sidebarOpen = false"
        class="absolute right-3 top-3 text-parchment/40 transition-colors hover:text-parchment md:hidden"
        aria-label="Fechar menu"
    >
        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
            <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
        </svg>
    </button>

    <div class="border-b border-accent/15 px-5 pb-7">
        <a href="{{ route('visao.escolher') }}" title="Trocar visão" class="group block no-underline">
            <svg
                class="mb-2 h-8 w-8 transition-[filter] duration-300 group-hover:drop-shadow-[0_0_10px_rgba(201,168,76,.7)]"
                viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"
            >
                <polygon points="32,4 60,52 4,52" stroke="#C9A84C" stroke-width="1.5" fill="rgba(201,168,76,.06)"/>
                <polygon points="32,16 50,46 14,46" stroke="#C9A84C" stroke-width=".8" fill="none" opacity=".5"/>
                <circle cx="32" cy="34" r="5" stroke="#C9A84C" stroke-width="1.2" fill="rgba(201,168,76,.15)"/>
                <line x1="32" y1="4" x2="32" y2="14" stroke="#C9A84C" stroke-width="1.2" opacity=".7"/>
            </svg>
            <div class="bg-gradient-to-br from-gold-light to-gold bg-clip-text font-display text-[.85rem] text-transparent">
                Forjado em D20
            </div>
        </a>
        <div class="mt-1 font-heading text-[.58rem] uppercase tracking-[.25em] text-accent/70">
            {{ $icones[$role] ?? '⚔' }} {{ $labels[$role] ?? 'Painel' }}
        </div>

        {{--
            Liga/desliga o modo alto contraste (ver resources/css/app.css e
            resources/js/alto-contraste.js) -- pensado pra apresentação em
            projetor, onde borda/texto em opacidade baixa (padrão do tema)
            costuma sumir de vez. x-data local só pro ESTADO VISUAL do botão
            (ícone/texto preenchido quando ligado); a classe de verdade quem
            aplica é window.alternarAltoContraste(), e o <script> no <head>
            de layouts/app.blade.php garante que já carrega ligado se a
            última escolha foi "ligado" (lido direto do localStorage, sem
            esperar o Alpine montar esse x-data aqui).
        --}}
        <div x-data="{ hc: window.altoContrasteAtivo() }" class="mt-3">
            <button
                type="button"
                @click="hc = window.alternarAltoContraste()"
                title="Alto contraste (pra apresentar em projetor)"
                class="flex w-full items-center gap-1.5 rounded border px-2 py-1 font-heading text-[.62rem] uppercase tracking-wider transition-colors"
                :class="hc ? 'border-accent bg-accent/25 text-accent' : 'border-accent/25 text-accent/50 hover:border-accent/50 hover:text-accent/80'"
            >
                <svg class="h-3.5 w-3.5 flex-shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
                    <circle cx="8" cy="8" r="6"/>
                    <path d="M8 2a6 6 0 0 1 0 12z" fill="currentColor" stroke="none"/>
                </svg>
                <span x-text="hc ? 'Contraste: ligado' : 'Alto contraste'"></span>
            </button>
        </div>
    </div>

    {{--
        overflow-y-auto: se a lista de itens do menu for mais alta que a tela, ela rola
        POR DENTRO do próprio nav, em vez de empurrar o rodapé (usuário/sair) pra fora
        da tela ou cortar itens sem jeito de alcançar.

        @click fecha o drawer no mobile ao clicar em qualquer link/item lá dentro — sem
        efeito no desktop, já que lá o sidebar fica sempre visível independente do estado.
    --}}
    <nav class="flex-1 overflow-y-auto py-5" @click="sidebarOpen = false">
        {{ $slot }}
    </nav>

    <div class="border-t border-accent/15 px-5 pt-5">
        <div class="flex items-center gap-3">
            <div class="flex h-[34px] w-[34px] flex-shrink-0 items-center justify-center rounded-full border border-accent/35 bg-accent/20 font-heading text-[.85rem] text-accent">
                {{ strtoupper(substr(auth()->user()->name ?? '?', 0, 1)) }}
            </div>
            <div class="min-w-0">
                <div class="truncate text-[.9rem] text-parchment/70">{{ auth()->user()->name ?? 'Convidado' }}</div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="border-b border-parchment/10 text-[.75rem] text-parchment/30 transition-colors hover:text-gold-light">
                        Sair
                    </button>
                </form>
            </div>
        </div>
    </div>
</aside>