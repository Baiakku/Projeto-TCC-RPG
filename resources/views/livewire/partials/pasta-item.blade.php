{{--
    Item recursivo da árvore de pastas. $pastas (coleção completa, plana) e as
    outras variáveis (pastaFiltro, pastasExpandidas, criandoPasta,
    criandoPastaEmId) vêm do escopo do @include pai -- Blade compartilha o
    escopo de variáveis entre @includes encadeados, então não precisam ser
    repassadas explicitamente em cada nível.
--}}
@php
    $filhas = $pastas->where('parent_id', $pasta->id)->sortBy('nome');
    $temFilhas = $filhas->isNotEmpty();
    $expandida = $pastasExpandidas[$pasta->id] ?? false;
    $selecionada = $pastaFiltro === (string) $pasta->id;
@endphp

<div wire:key="pasta-{{ $pasta->id }}">
    <div
        style="padding-left: {{ $nivel * 14 }}px"
        ondragover="event.preventDefault()"
        ondragenter="event.currentTarget.classList.add('ring-1','ring-accent/50')"
        ondragleave="event.currentTarget.classList.remove('ring-1','ring-accent/50')"
        wire:drop.prevent="moverNotaParaPasta($event.dataTransfer.getData('text/plain'), {{ $pasta->id }})"
        @class([
            'group flex items-center gap-1 rounded px-1.5 py-1.5 text-[.8rem] transition-colors',
            'bg-accent/10 text-accent' => $selecionada,
            'text-parchment/55 hover:bg-white/[.04] hover:text-parchment/80' => ! $selecionada,
        ])
    >
        @if ($temFilhas)
            <button type="button" wire:click="alternarExpandirPasta({{ $pasta->id }})"
                class="flex h-4 w-4 flex-shrink-0 items-center justify-center text-parchment/40 hover:text-parchment/70">
                <svg class="h-2.5 w-2.5 transition-transform {{ $expandida ? 'rotate-90' : '' }}" viewBox="0 0 8 8" fill="currentColor"><path d="M1 0l6 4-6 4z"/></svg>
            </button>
        @else
            <span class="w-4 flex-shrink-0"></span>
        @endif

        <button type="button" wire:click="filtrarPorPasta('{{ $pasta->id }}')" class="min-w-0 flex-1 truncate text-left">
            {{ $pasta->nome }} <span class="opacity-50">({{ $pasta->notas_count }})</span>
        </button>

        <button type="button" wire:click="iniciarCriacaoPasta({{ $pasta->id }})" title="Nova subpasta"
            class="flex h-4 w-4 flex-shrink-0 items-center justify-center text-transparent transition-colors group-hover:text-parchment/30 hover:!text-accent">
            <svg class="h-3 w-3" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 2v8M2 6h8" stroke-linecap="round"/></svg>
        </button>
        <button type="button" wire:click="excluirPasta({{ $pasta->id }})"
            wire:confirm="Excluir a pasta &quot;{{ addslashes($pasta->nome) }}&quot;? As subpastas viram pastas de topo e as notas não são apagadas, só ficam sem pasta."
            title="Excluir pasta"
            class="flex h-4 w-4 flex-shrink-0 items-center justify-center text-transparent transition-colors group-hover:text-parchment/30 hover:!text-ember">
            <svg class="h-3 w-3" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 2l8 8M10 2l-8 8"/></svg>
        </button>
    </div>

    @if ($criandoPasta && $criandoPastaEmId === $pasta->id)
        <div style="padding-left: {{ ($nivel + 1) * 14 + 18 }}px" class="flex items-center gap-1.5 py-1">
            <input type="text" wire:model="novaPastaNome" autofocus
                wire:keydown.enter="criarPasta"
                wire:keydown.escape="$set('criandoPasta', false)"
                placeholder="Nome da subpasta..."
                class="w-36 rounded border border-accent/30 bg-white/[.04] px-2 py-1 text-[.78rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
            <button type="button" wire:click="criarPasta" class="text-accent hover:text-gold-light">
                <svg class="h-3.5 w-3.5" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7.5l3 3 5-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </div>
    @endif

    @if ($temFilhas && $expandida)
        @foreach ($filhas as $filha)
            @include('livewire.partials.pasta-item', ['pasta' => $filha, 'nivel' => $nivel + 1])
        @endforeach
    @endif
</div>
