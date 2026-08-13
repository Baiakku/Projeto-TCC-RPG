<div>
    <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                {{ $modulo->nome }}
            </h1>
            <p class="mt-1 text-parchment/40">
                {{ $conteudos->count() }} {{ Str::plural('item', $conteudos->count()) }} no catálogo
            </p>
        </div>
        <x-btn-primary href="{{ route('criador.sistemas.modulos.conteudos.create', [$modulo->sistema, $modulo]) }}">
            + Novo Item
        </x-btn-primary>
    </div>

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif
    @if (session('erro'))
        <x-alert type="error">{{ session('erro') }}</x-alert>
    @endif

    <div class="mb-7 flex flex-wrap items-center gap-3">
        <div class="relative min-w-[220px] flex-1">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-parchment/30"
                 viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.5">
                <circle cx="6" cy="6" r="4"/><path d="M10 10l2.5 2.5" stroke-linecap="round"/>
            </svg>
            <input
                type="text" wire:model.live.debounce.300ms="busca" autocomplete="off"
                placeholder="Buscar itens..."
                class="w-full rounded border border-accent/20 bg-white/[.04] py-2.5 pl-9 pr-3 text-parchment placeholder:text-parchment/25 transition-colors focus:border-accent/40 focus:outline-none focus:ring-2 focus:ring-accent/10"
            >
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ([null => 'Todos', 'privado' => 'Privado', 'campanha' => 'Campanha', 'publico' => 'Público'] as $valor => $label)
                <button type="button" wire:click="filtrar({{ $valor ? "'{$valor}'" : 'null' }})"
                    @class([
                        'rounded-full border px-3.5 py-1.5 font-heading text-[.68rem] uppercase tracking-wider transition-colors',
                        'border-accent/50 bg-accent/15 text-accent' => $filtro == $valor,
                        'border-white/10 text-parchment/40 hover:border-white/20 hover:text-parchment/70' => $filtro != $valor,
                    ])>
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($conteudos->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <div class="mb-1 font-heading text-lg text-parchment/70">
                {{ $busca || $filtro ? 'Nenhum item encontrado' : 'Catálogo vazio' }}
            </div>
            <p class="mx-auto mb-6 max-w-sm text-parchment/35">
                Cadastre a primeira entrada desse módulo (ex: uma magia, uma criatura, um item).
            </p>
            <x-btn-primary href="{{ route('criador.sistemas.modulos.conteudos.create', [$modulo->sistema, $modulo]) }}">
                + Criar Primeiro Item
            </x-btn-primary>
        </div>
    @else
        @php
            $visLabels = ['privado' => 'Privado', 'campanha' => 'Campanha', 'publico' => 'Público'];
            $visCores  = [
                'privado'  => 'border-white/15 bg-white/5 text-parchment/50',
                'campanha' => 'border-sky-500/25 bg-sky-500/10 text-sky-300',
                'publico'  => 'border-emerald-500/25 bg-emerald-500/10 text-emerald-300',
            ];
        @endphp
        <div class="flex flex-col gap-3">
            @foreach ($conteudos as $conteudo)
                <div wire:key="conteudo-{{ $conteudo->id }}"
                     class="flex flex-wrap items-center gap-4 rounded border border-accent/15 bg-ink/65 p-4 backdrop-blur-sm transition-colors hover:border-accent/35">
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('criador.sistemas.modulos.conteudos.show', [$modulo->sistema, $modulo, $conteudo]) }}"
                           class="font-heading text-parchment no-underline hover:text-[rgb(var(--accent-light))]">
                            {{ $conteudo->nome }}
                        </a>
                        @if ($conteudo->descricao)
                            <div class="mt-0.5 truncate text-[.85rem] text-parchment/40">
                                {{ Str::limit($conteudo->descricao, 90) }}
                            </div>
                        @endif
                    </div>

                    <span class="rounded-full border px-2.5 py-0.5 font-heading text-[.6rem] uppercase tracking-wider {{ $visCores[$conteudo->visibilidade] }}">
                        {{ $visLabels[$conteudo->visibilidade] }}
                    </span>

                    <div class="flex items-center gap-1.5">
                        <a href="{{ route('criador.sistemas.modulos.conteudos.show', [$modulo->sistema, $modulo, $conteudo]) }}" title="Ver"
                           class="flex h-8 w-8 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-white/5 hover:text-parchment">
                            <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4">
                                <path d="M1 6.5s2.2-4.5 5.5-4.5S12 6.5 12 6.5s-2.2 4.5-5.5 4.5S1 6.5 1 6.5z"/><circle cx="6.5" cy="6.5" r="1.8"/>
                            </svg>
                        </a>
                        <a href="{{ route('criador.sistemas.modulos.conteudos.edit', [$modulo->sistema, $modulo, $conteudo]) }}" title="Editar"
                           class="flex h-8 w-8 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-white/5 hover:text-parchment">
                            <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4">
                                <path d="M8.5 2l2.5 2.5-7 7H1.5v-2.5l7-7z"/>
                            </svg>
                        </a>
                        <button type="button" title="Excluir"
                            wire:click="confirmarExclusao({{ $conteudo->id }}, '{{ addslashes($conteudo->nome) }}')"
                            class="flex h-8 w-8 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-ember/15 hover:text-ember">
                            <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4">
                                <path d="M2 4h9M4.5 4V2.5h4V4M4 4l.7 6.5h3.6L9 4"/>
                            </svg>
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($confirmandoExclusaoId)
        <div wire:click.self="cancelarExclusao"
             class="fixed inset-0 z-[100] flex items-center justify-center bg-black/75 p-4">
            <div class="w-full max-w-sm rounded border border-accent/30 bg-[#14141c] p-7 shadow-2xl">
                <div class="mb-3 font-heading text-base text-[rgb(var(--accent-light))]">Excluir Item</div>
                <p class="mb-6 text-[.95rem] leading-relaxed text-parchment/60">
                    Tem certeza que deseja excluir <strong class="text-parchment">{{ $confirmandoExclusaoNome }}</strong>?
                </p>
                <div class="flex justify-end gap-3">
                    <button wire:click="cancelarExclusao"
                        class="rounded border border-white/15 px-4 py-2 font-heading text-[.66rem] uppercase tracking-wider text-parchment/50 transition-colors hover:text-parchment">
                        Cancelar
                    </button>
                    <button wire:click="excluir"
                        class="rounded border border-ember/50 bg-gradient-to-br from-ember-dark via-ember to-ember-dark px-4 py-2 font-heading text-[.66rem] uppercase tracking-wider text-parchment transition-all hover:brightness-110">
                        Sim, excluir
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
