<div class="rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm">
    <div class="mb-4 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.2em] text-accent/50">
        Campos deste Módulo
        <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
    </div>

    @php
        $tipoLabels = [
            'texto'    => 'Texto',
            'numero'   => 'Número',
            'lista'    => 'Lista de opções',
            'booleano' => 'Sim / Não',
            'dado'     => 'Dado (ex: 1d6)',
        ];
    @endphp

    @if ($campos->isEmpty())
        <p class="mb-5 rounded border border-dashed border-parchment/10 p-5 text-center text-[.9rem] italic text-parchment/30">
            Nenhum campo definido ainda. Adicione o primeiro abaixo.
        </p>
    @else
        <div class="mb-5 flex flex-col gap-2">
            @foreach ($campos as $campo)
                <div wire:key="campo-{{ $campo->id }}"
                     class="rounded border border-white/10 bg-white/[.02] p-3.5">

                    @if ($editandoId === $campo->id)
                        {{-- ── modo edição inline ── --}}
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="text" wire:model="editNome" placeholder="Nome do campo"
                                class="min-w-[140px] flex-1 rounded border border-accent/30 bg-white/[.04] px-3 py-1.5 text-[.88rem] text-parchment focus:border-accent/50 focus:outline-none">

                            <select wire:model.live="editTipo"
                                class="rounded border border-accent/30 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                                @foreach ($tipoLabels as $valor => $label)
                                    <option value="{{ $valor }}" class="bg-ink">{{ $label }}</option>
                                @endforeach
                            </select>

                            <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                                <input type="checkbox" wire:model="editNecessario" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                                Obrigatório
                            </label>

                            @if ($editTipo === 'lista')
                                <input type="text" wire:model="editOpcoes" placeholder="opção 1, opção 2, opção 3..."
                                    class="w-full rounded border border-accent/30 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                            @endif

                            <div class="ml-auto flex gap-2">
                                <button wire:click="salvarEdicao"
                                    class="rounded border border-accent/50 bg-accent/15 px-3 py-1 font-heading text-[.62rem] uppercase tracking-wider text-accent hover:bg-accent/25">
                                    Salvar
                                </button>
                                <button wire:click="cancelarEdicao"
                                    class="rounded border border-white/15 px-3 py-1 font-heading text-[.62rem] uppercase tracking-wider text-parchment/50 hover:text-parchment">
                                    Cancelar
                                </button>
                            </div>
                        </div>
                    @else
                        {{-- ── modo exibição ── --}}
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="flex flex-col gap-0.5">
                                <button wire:click="mover({{ $campo->id }}, 'up')" title="Mover pra cima"
                                    class="flex h-3.5 w-3.5 items-center justify-center text-parchment/25 hover:text-parchment/60">
                                    <svg viewBox="0 0 10 6" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M1 5l4-4 4 4"/></svg>
                                </button>
                                <button wire:click="mover({{ $campo->id }}, 'down')" title="Mover pra baixo"
                                    class="flex h-3.5 w-3.5 items-center justify-center text-parchment/25 hover:text-parchment/60">
                                    <svg viewBox="0 0 10 6" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M1 1l4 4 4-4"/></svg>
                                </button>
                            </div>

                            <div class="min-w-0 flex-1">
                                <span class="text-[.9rem] text-parchment">{{ $campo->nome }}</span>
                                @if ($campo->necessario)
                                    <span class="ml-1.5 text-[.7rem] text-ember/70">*obrigatório</span>
                                @endif
                            </div>

                            <span class="rounded-full border border-accent/20 bg-accent/10 px-2.5 py-0.5 font-heading text-[.6rem] uppercase tracking-wider text-accent/80">
                                {{ $tipoLabels[$campo->tipo] ?? $campo->tipo }}
                            </span>

                            @if ($campo->tipo === 'lista' && $campo->opcoes_json)
                                <span class="text-[.75rem] text-parchment/30">{{ implode(' · ', $campo->opcoes_json) }}</span>
                            @endif

                            <div class="ml-auto flex items-center gap-1.5">
                                <button wire:click="editar({{ $campo->id }})" title="Editar"
                                    class="flex h-7 w-7 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-white/5 hover:text-parchment">
                                    <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-3.5 w-3.5">
                                        <path d="M8.5 2l2.5 2.5-7 7H1.5v-2.5l7-7z"/>
                                    </svg>
                                </button>
                                <button wire:click="excluir({{ $campo->id }})" title="Excluir"
                                    wire:confirm="Excluir este campo?"
                                    class="flex h-7 w-7 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-ember/15 hover:text-ember">
                                    <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-3.5 w-3.5">
                                        <path d="M2 4h9M4.5 4V2.5h4V4M4 4l.7 6.5h3.6L9 4"/>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- ── adicionar novo campo ── --}}
    <div class="rounded border border-dashed border-accent/25 p-4">
        <div class="mb-3 font-heading text-[.68rem] uppercase tracking-wider text-parchment/40">Adicionar Campo</div>
        <div class="flex flex-wrap items-center gap-2">
            <input type="text" wire:model="novoNome" placeholder="Nome (ex: Dano, Alcance, Escola)"
                class="min-w-[160px] flex-1 rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">

            <select wire:model.live="novoTipo"
                class="rounded border border-accent/25 bg-white/[.04] px-2.5 py-2 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                @foreach ($tipoLabels as $valor => $label)
                    <option value="{{ $valor }}" class="bg-ink">{{ $label }}</option>
                @endforeach
            </select>

            <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                <input type="checkbox" wire:model="novoNecessario" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                Obrigatório
            </label>

            @if ($novoTipo === 'lista')
                <input type="text" wire:model="novoOpcoes" placeholder="opção 1, opção 2, opção 3..."
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
            @endif

            @error('novoNome')
                <span class="w-full text-[.78rem] text-red-400">{{ $message }}</span>
            @enderror

            <button wire:click="adicionar"
                class="ml-auto rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-2 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                + Adicionar
            </button>
        </div>
    </div>
</div>
