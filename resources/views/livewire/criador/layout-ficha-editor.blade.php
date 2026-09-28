<div>
    @if ($modulos->isEmpty())
        <p class="rounded border border-dashed border-parchment/10 p-8 text-center italic text-parchment/30">
            Este sistema ainda não tem nenhum módulo. Crie um em
            <a href="{{ route('criador.sistemas.modulos.index', $sistema) }}" class="text-accent underline">Módulos</a> primeiro.
        </p>
    @else
        @foreach ($modulos as $modulo)
            <div class="mb-6 rounded border border-accent/15 bg-black/20 p-4" wire:key="modulo-{{ $modulo->id }}">
                <div class="mb-3 flex flex-wrap items-center gap-2 font-heading text-[.75rem] uppercase tracking-[.15em] text-accent/60">
                    {{-- setas de reordenar -- mesmo mecanismo de ordem que
                         ModulosIndex::mover() já usa (troca a "ordem" com o
                         vizinho), só que direto nesta tela, cobrindo
                         módulo de ficha E de catálogo juntos (é a mesma
                         sequência que a ficha de verdade do jogador usa
                         pra mostrar as seções, uma atrás da outra). --}}
                    <div class="flex flex-col gap-0.5">
                        <button wire:click="mover({{ $modulo->id }}, 'up')" title="Mover pra cima"
                            @if ($loop->first) disabled @endif
                            class="flex h-3.5 w-3.5 items-center justify-center text-parchment/25 hover:text-parchment/60 disabled:pointer-events-none disabled:opacity-20">
                            <svg viewBox="0 0 10 6" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M1 5l4-4 4 4"/></svg>
                        </button>
                        <button wire:click="mover({{ $modulo->id }}, 'down')" title="Mover pra baixo"
                            @if ($loop->last) disabled @endif
                            class="flex h-3.5 w-3.5 items-center justify-center text-parchment/25 hover:text-parchment/60 disabled:pointer-events-none disabled:opacity-20">
                            <svg viewBox="0 0 10 6" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M1 1l4 4 4-4"/></svg>
                        </button>
                    </div>

                    {{ $modulo->nome }}
                    <span class="rounded-full border border-white/10 px-2 py-0.5 text-[.6rem] normal-case tracking-normal text-parchment/35">
                        {{ $modulo->ehFicha() ? 'atributos da ficha' : 'catálogo' }}
                    </span>
                    <span class="h-px flex-1 bg-gradient-to-r from-accent/15 to-transparent"></span>
                    @if ($modulo->ehFicha())
                        <span class="normal-case tracking-normal text-[.72rem] italic text-parchment/25">arraste pra mover, puxe o canto pra redimensionar</span>
                    @endif
                </div>

                @if ($modulo->ehFicha())
                    @include('livewire.criador._ficha-layout-editor', ['modulo' => $modulo, 'campos' => $modulo->campos])
                @else
                    {{-- módulo de catálogo não tem grid de campo -- na ficha
                         de verdade ele aparece como uma lista de itens
                         escolhidos + um seletor pra adicionar mais (ver
                         App\Livewire\Jogador\FichaEditor). Aqui é só uma
                         prévia de mentirinha (não funcional, não existe
                         Ficha nenhuma sendo editada) pra mostrar onde essa
                         seção cai na sequência -- o que dá pra mexer aqui é
                         a ORDEM (setas acima), não o conteúdo. --}}
                    <div class="rounded border border-dashed border-white/10 bg-white/[.02] p-4">
                        <p class="mb-3 text-[.78rem] text-parchment/40">
                            {{ $modulo->conteudos_count }} {{ Str::plural('item', $modulo->conteudos_count) }} público{{ $modulo->conteudos_count != 1 ? 's' : '' }} nesse catálogo --
                            na ficha, o jogador escolhe um ou mais itens daqui.
                        </p>
                        <div class="flex flex-wrap items-center gap-2 opacity-50">
                            <div class="min-w-[180px] flex-1 rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment/40">Selecione...</div>
                            <div class="shrink-0 rounded border border-accent/50 bg-accent/10 px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-accent">Adicionar</div>
                        </div>
                    </div>
                @endif
            </div>
        @endforeach
    @endif

    @if ($totalOcultos > 0)
        <p class="text-center text-[.78rem] italic text-parchment/30">
            {{ $totalOcultos }} {{ Str::plural('módulo', $totalOcultos) }} inativo{{ $totalOcultos != 1 ? 's' : '' }} ou só pro mestre não {{ $totalOcultos != 1 ? 'aparecem' : 'aparece' }} aqui -- o jogador também não veria. Gerencie em
            <a href="{{ route('criador.sistemas.modulos.index', $sistema) }}" class="text-accent underline">Módulos</a>.
        </p>
    @endif
</div>
