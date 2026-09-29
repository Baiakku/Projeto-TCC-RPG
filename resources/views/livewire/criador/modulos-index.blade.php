<div>
    <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Módulos — {{ $sistema->nome }}
            </h1>
            <p class="mt-1 text-parchment/40">
                {{ $modulos->count() }} {{ Str::plural('módulo', $modulos->count()) }}
            </p>
        </div>
        <x-btn-primary href="{{ route('criador.sistemas.modulos.create', $sistema) }}">
            + Novo Módulo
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
                placeholder="Buscar módulos..."
                class="w-full rounded border border-accent/20 bg-white/[.04] py-2.5 pl-9 pr-3 text-parchment placeholder:text-parchment/25 transition-colors focus:border-accent/40 focus:outline-none focus:ring-2 focus:ring-accent/10"
            >
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ([null => 'Todos', 'ativos' => 'Ativos', 'inativos' => 'Inativos'] as $valor => $label)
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

    @if ($modulos->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <div class="mb-1 font-heading text-lg text-parchment/70">
                {{ $busca || $filtro ? 'Nenhum módulo encontrado' : 'Nenhum módulo ainda' }}
            </div>
            <p class="mx-auto mb-6 max-w-sm text-parchment/35">
                Módulos organizam o que compõe esse sistema — classes, raças, magias, itens, criaturas...
            </p>
            <x-btn-primary href="{{ route('criador.sistemas.modulos.create', $sistema) }}">+ Criar Primeiro Módulo</x-btn-primary>
        </div>
    @else
        <div class="flex flex-col gap-3">
            @foreach ($modulos as $modulo)
                <div wire:key="modulo-{{ $modulo->id }}"
                     class="flex flex-wrap items-center gap-4 rounded border border-accent/15 bg-ink/65 p-4 backdrop-blur-sm transition-colors hover:border-accent/35">
                    @if (! $busca && ! $filtro)
                        <div class="flex flex-col gap-0.5">
                            <button wire:click="mover({{ $modulo->id }}, 'up')" title="Mover pra cima"
                                class="flex h-3.5 w-3.5 items-center justify-center text-parchment/25 hover:text-parchment/60">
                                <svg viewBox="0 0 10 6" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M1 5l4-4 4 4"/></svg>
                            </button>
                            <button wire:click="mover({{ $modulo->id }}, 'down')" title="Mover pra baixo"
                                class="flex h-3.5 w-3.5 items-center justify-center text-parchment/25 hover:text-parchment/60">
                                <svg viewBox="0 0 10 6" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M1 1l4 4 4-4"/></svg>
                            </button>
                        </div>
                    @endif

                    <div class="flex h-[42px] w-[42px] flex-shrink-0 items-center justify-center rounded-full border border-accent/25 bg-accent/10">
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#6B9FD4" stroke-width="1.4">
                            <path d="M4 3h9M4 3v14M4 17h9M13 3v14"/>
                        </svg>
                    </div>

                    <div class="min-w-0 flex-1">
                        <a href="{{ route('criador.sistemas.modulos.edit', [$sistema, $modulo]) }}"
                           class="font-heading text-parchment no-underline hover:text-[rgb(var(--accent-light))]">
                            {{ $modulo->nome }}
                        </a>
                        <div class="mt-0.5 text-[.85rem] text-parchment/40">
                            {{ $modulo->campos_count }} {{ Str::plural('campo', $modulo->campos_count) }} · {{ $modulo->conteudos_count }} {{ Str::plural('item', $modulo->conteudos_count) }} no catálogo
                        </div>
                    </div>

                    <button type="button" wire:click="alternarAtivo({{ $modulo->id }})"
                        @class([
                            'rounded-full border px-3 py-1 font-heading text-[.6rem] uppercase tracking-wider transition-colors',
                            'border-emerald-600/25 bg-emerald-600/10 text-emerald-300' => $modulo->ativo,
                            'border-white/10 bg-white/5 text-parchment/40' => ! $modulo->ativo,
                        ])>
                        {{ $modulo->ativo ? 'Ativo' : 'Inativo' }}
                    </button>

                    @if ($modulo->ehCatalogo())
                        <button type="button" wire:click="alternarVisivelParaJogador({{ $modulo->id }})"
                            title="Controla se este módulo aparece na ficha do jogador (ex: 'Criaturas' costuma ser só pro mestre)"
                            @class([
                                'rounded-full border px-3 py-1 font-heading text-[.6rem] uppercase tracking-wider transition-colors',
                                'border-sky-500/25 bg-sky-500/10 text-sky-300' => $modulo->visivel_para_jogador,
                                'border-white/10 bg-white/5 text-parchment/40' => ! $modulo->visivel_para_jogador,
                            ])>
                            {{ $modulo->visivel_para_jogador ? 'Visível ao Jogador' : 'Só Mestre' }}
                        </button>

                        <button type="button" wire:click="alternarSelecaoUnica({{ $modulo->id }})"
                            title="O jogador só pode ter 1 item deste catálogo por vez (ex: Raça, Antecedente)"
                            @class([
                                'rounded-full border px-3 py-1 font-heading text-[.6rem] uppercase tracking-wider transition-colors',
                                'border-lore/25 bg-lore/10 text-lore' => $modulo->selecao_unica,
                                'border-white/10 bg-white/5 text-parchment/40' => ! $modulo->selecao_unica,
                            ])>
                            {{ $modulo->selecao_unica ? 'Escolha Única' : 'Vários Itens' }}
                        </button>
                    @endif

                    <div class="flex items-center gap-1.5">
                        <a href="{{ route('criador.sistemas.modulos.edit', [$sistema, $modulo]) }}" title="Editar"
                           class="flex h-8 w-8 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-white/5 hover:text-parchment">
                            <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4">
                                <path d="M8.5 2l2.5 2.5-7 7H1.5v-2.5l7-7z"/>
                            </svg>
                        </a>
                        <button type="button" title="Excluir"
                            wire:click="confirmarExclusao({{ $modulo->id }}, '{{ addslashes($modulo->nome) }}')"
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
                <div class="mb-3 font-heading text-base text-[rgb(var(--accent-light))]">Excluir Módulo</div>
                <p class="mb-6 text-[.95rem] leading-relaxed text-parchment/60">
                    Tem certeza que deseja excluir <strong class="text-parchment">{{ $confirmandoExclusaoNome }}</strong>?
                    Todos os campos definidos nele também serão removidos.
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
