<div>
    <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Catálogo de Itens
            </h1>
            <p class="mt-1 text-parchment/40">
                {{ $itens->total() }} {{ Str::plural('item', $itens->total()) }} em todos os seus sistemas
            </p>
        </div>
    </div>

    <div class="mb-7 flex flex-wrap items-center gap-3">
        <div class="relative min-w-[200px] flex-1">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-parchment/30"
                 viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.5">
                <circle cx="6" cy="6" r="4"/><path d="M10 10l2.5 2.5" stroke-linecap="round"/>
            </svg>
            <input
                type="text" wire:model.live.debounce.400ms="busca" autocomplete="off"
                placeholder="Buscar itens..."
                class="w-full rounded border border-accent/20 bg-white/[.04] py-2.5 pl-9 pr-3 text-parchment placeholder:text-parchment/25 transition-colors focus:border-accent/40 focus:outline-none focus:ring-2 focus:ring-accent/10"
            >
        </div>

        <select wire:model.live="sistemaFiltro"
            class="rounded border border-white/10 bg-white/[.03] px-3 py-2.5 text-[.85rem] text-parchment/70 focus:border-accent/40 focus:outline-none">
            <option value="" class="bg-ink">Todos os sistemas</option>
            @foreach ($sistemas as $s)
                <option value="{{ $s->id }}" class="bg-ink">{{ $s->nome }}</option>
            @endforeach
        </select>

        @if ($sistemaFiltro && $modulosDisponiveis->isNotEmpty())
            <select wire:model.live="moduloFiltro"
                class="rounded border border-white/10 bg-white/[.03] px-3 py-2.5 text-[.85rem] text-parchment/70 focus:border-accent/40 focus:outline-none">
                <option value="" class="bg-ink">Todos os módulos</option>
                @foreach ($modulosDisponiveis as $m)
                    <option value="{{ $m->id }}" class="bg-ink">{{ $m->nome }}</option>
                @endforeach
            </select>
        @endif

        <div class="flex flex-wrap gap-2">
            @foreach ([null => 'Todos', 'privado' => 'Privado', 'campanha' => 'Campanha', 'publico' => 'Público'] as $valor => $label)
                <button type="button" wire:click="filtrarVisibilidade({{ $valor ? "'{$valor}'" : 'null' }})"
                    @class([
                        'rounded-full border px-3.5 py-1.5 font-heading text-[.68rem] uppercase tracking-wider transition-colors',
                        'border-accent/50 bg-accent/15 text-accent' => $visibilidadeFiltro == $valor,
                        'border-white/10 text-parchment/40 hover:border-white/20 hover:text-parchment/70' => $visibilidadeFiltro != $valor,
                    ])>
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($itens->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <div class="mb-1 font-heading text-lg text-parchment/70">Nenhum item encontrado</div>
            <p class="mx-auto max-w-sm text-parchment/35">
                Tente ajustar a busca ou os filtros, ou cadastre o primeiro item dentro de um módulo.
            </p>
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
            @foreach ($itens as $item)
                <div class="flex flex-wrap items-center gap-4 rounded border border-accent/15 bg-ink/65 p-4 backdrop-blur-sm transition-colors hover:border-accent/35">
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('criador.sistemas.modulos.conteudos.show', [$item->modulo->sistema, $item->modulo, $item]) }}"
                           class="font-heading text-parchment no-underline hover:text-[rgb(var(--accent-light))]">
                            {{ $item->nome }}
                        </a>
                        <div class="mt-0.5 text-[.85rem] text-parchment/40">
                            {{ $item->modulo->sistema->nome }} · {{ $item->modulo->nome }}
                        </div>
                    </div>

                    <span class="rounded-full border px-2.5 py-0.5 font-heading text-[.6rem] uppercase tracking-wider {{ $visCores[$item->visibilidade] }}">
                        {{ $visLabels[$item->visibilidade] }}
                    </span>

                    <div class="flex items-center gap-1.5">
                        <a href="{{ route('criador.sistemas.modulos.conteudos.show', [$item->modulo->sistema, $item->modulo, $item]) }}" title="Ver"
                           class="flex h-8 w-8 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-white/5 hover:text-parchment">
                            <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4">
                                <path d="M1 6.5s2.2-4.5 5.5-4.5S12 6.5 12 6.5s-2.2 4.5-5.5 4.5S1 6.5 1 6.5z"/><circle cx="6.5" cy="6.5" r="1.8"/>
                            </svg>
                        </a>
                        <a href="{{ route('criador.sistemas.modulos.conteudos.edit', [$item->modulo->sistema, $item->modulo, $item]) }}" title="Editar"
                           class="flex h-8 w-8 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-white/5 hover:text-parchment">
                            <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4">
                                <path d="M8.5 2l2.5 2.5-7 7H1.5v-2.5l7-7z"/>
                            </svg>
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-8 flex justify-center [&_a]:rounded [&_a]:px-3 [&_a]:py-1.5 [&_a]:text-parchment/60 [&_a]:no-underline [&_a:hover]:bg-accent/10 [&_a:hover]:text-accent [&_span]:text-parchment/30 [&_svg]:hidden">
            {{ $itens->links() }}
        </div>
    @endif
</div>
