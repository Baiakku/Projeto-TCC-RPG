<div>
    {{-- cabeçalho com contagem reativa --}}
    <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-gold-light to-gold bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Minhas Campanhas
            </h1>
            <p class="mt-1 text-parchment/40">
                {{ $campanhas->total() }}
                {{ Str::plural('campanha', $campanhas->total()) }}
                encontrada{{ $campanhas->total() != 1 ? 's' : '' }}
                @if($busca)
                    para "<strong class="text-parchment/60">{{ $busca }}</strong>"
                @endif
            </p>
        </div>
        <x-btn-primary href="{{ route('mestre.campanhas.create') }}">
            + Nova Campanha
        </x-btn-primary>
    </div>

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    {{-- busca + filtros --}}
    <div class="mb-7 flex flex-wrap items-center gap-3">
        <div class="relative min-w-[220px] flex-1">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-parchment/30"
                 viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.5">
                <circle cx="6" cy="6" r="4"/><path d="M10 10l2.5 2.5" stroke-linecap="round"/>
            </svg>
            {{--
                wire:model.live.debounce.400ms: cada tecla atualiza $busca no servidor
                (com 400ms de espera após parar de digitar), o componente reconsulta o
                banco e o Livewire troca só o HTML da lista -- sem reload, sem <form>,
                sem GET na URL sendo enviado manualmente.
            --}}
            <input
                type="text" wire:model.live.debounce.400ms="busca" autocomplete="off"
                placeholder="Buscar campanhas..."
                class="w-full rounded border border-accent/20 bg-white/[.04] py-2.5 pl-9 pr-3 text-parchment placeholder:text-parchment/25 transition-colors focus:border-accent/40 focus:outline-none focus:ring-2 focus:ring-accent/10"
            >
        </div>

        <div class="flex flex-wrap gap-2">
            @php
                $filtros = [null => 'Todas', 'ativa' => 'Ativas', 'pausada' => 'Pausadas', 'encerrada' => 'Encerradas'];
            @endphp
            @foreach ($filtros as $valor => $label)
                <button
                    type="button"
                    wire:click="filtrarStatus({{ $valor ? "'{$valor}'" : 'null' }})"
                    @class([
                        'rounded-full border px-3.5 py-1.5 font-heading text-[.68rem] uppercase tracking-wider transition-colors',
                        'border-accent/50 bg-accent/15 text-accent' => $status == $valor,
                        'border-white/10 text-parchment/40 hover:border-white/20 hover:text-parchment/70' => $status != $valor,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    {{--
        wire:loading.class troca a opacidade da lista pra dar um feedback visual sutil
        enquanto o Livewire busca os novos resultados no servidor (a requisição AJAX
        leva uns 100-300ms; sem isso a lista trocaria "seca", sem indicar que algo
        está acontecendo).
    --}}
    <div wire:loading.class="opacity-40" wire:target="busca,filtrarStatus" class="transition-opacity">

        @if ($campanhas->isEmpty())
            <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
                <svg class="mx-auto mb-4 h-10 w-10" viewBox="0 0 32 32" fill="none" stroke="#C0441A" stroke-width="1.4">
                    <path d="M4 20V8l8-4 8 4v12"/><path d="M9 20v-6h5v6"/>
                    <path d="M16 12v8l4 2 4-2v-8l-4-2-4 2z"/>
                </svg>
                <div class="mb-1 font-heading text-lg text-parchment/70">
                    {{ $busca || $status ? 'Nenhuma campanha encontrada' : 'Sua primeira aventura aguarda' }}
                </div>
                <p class="mx-auto mb-6 max-w-sm text-parchment/35">
                    @if($busca)
                        Nenhuma campanha com esse nome. Tente outra busca.
                    @elseif($status)
                        Nenhuma campanha com status "{{ $status }}".
                    @else
                        Crie sua primeira campanha e convide seus jogadores.
                    @endif
                </p>
                @if($busca || $status)
                    <button type="button" wire:click="$set('busca', ''); filtrarStatus(null)"
                        class="rounded border border-accent/50 px-5 py-2.5 font-heading text-[.7rem] uppercase tracking-wider text-accent transition-colors hover:bg-accent/10">
                        Limpar filtros
                    </button>
                @else
                    <x-btn-primary href="{{ route('mestre.campanhas.create') }}">+ Criar Primeira Campanha</x-btn-primary>
                @endif
            </div>
        @else
            <div class="flex flex-col gap-3">
                @foreach ($campanhas as $campanha)
                    <div class="flex flex-wrap items-center gap-4 rounded border border-accent/15 bg-ink/65 p-4 backdrop-blur-sm transition-colors hover:border-accent/35">
                        <div class="flex h-[42px] w-[42px] flex-shrink-0 items-center justify-center rounded-full border border-accent/25 bg-accent/10">
                            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#C0441A" stroke-width="1.5">
                                <path d="M3 17V6l7-3 7 3v11"/><path d="M8 17v-5h4v5"/>
                            </svg>
                        </div>

                        <div class="min-w-0 flex-1">
                            <a href="{{ route('mestre.campanhas.show', $campanha) }}"
                               class="font-heading text-parchment no-underline hover:text-gold-light">
                                {{ $campanha->nome }}
                            </a>
                            <div class="mt-0.5 flex flex-wrap gap-x-3 gap-y-0.5 text-[.85rem] text-parchment/40">
                                <span>{{ $campanha->sistema->nome }}</span>
                                <span>{{ $campanha->jogadores_count }} {{ Str::plural('jogador', $campanha->jogadores_count) }}</span>
                                <span>{{ $campanha->created_at->diffForHumans() }}</span>
                            </div>
                        </div>

                        <x-status-badge :status="$campanha->status" />

                        <div class="flex items-center gap-1.5">
                            <a href="{{ route('mestre.campanhas.show', $campanha) }}" title="Ver"
                               class="flex h-8 w-8 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-white/5 hover:text-parchment">
                                <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4">
                                    <path d="M1 6.5s2.2-4.5 5.5-4.5S12 6.5 12 6.5s-2.2 4.5-5.5 4.5S1 6.5 1 6.5z"/><circle cx="6.5" cy="6.5" r="1.8"/>
                                </svg>
                            </a>
                            <a href="{{ route('mestre.campanhas.edit', $campanha) }}" title="Editar"
                               class="flex h-8 w-8 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-white/5 hover:text-parchment">
                                <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4">
                                    <path d="M8.5 2l2.5 2.5-7 7H1.5v-2.5l7-7z"/>
                                </svg>
                            </a>
                            <button
                                type="button" title="Excluir"
                                wire:click="confirmarExclusao({{ $campanha->id }}, '{{ addslashes($campanha->nome) }}')"
                                class="flex h-8 w-8 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-ember/15 hover:text-ember"
                            >
                                <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4">
                                    <path d="M2 4h9M4.5 4V2.5h4V4M4 4l.7 6.5h3.6L9 4"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-8 flex justify-center [&_a]:rounded [&_a]:px-3 [&_a]:py-1.5 [&_a]:text-parchment/60 [&_a]:no-underline [&_a:hover]:bg-accent/10 [&_a:hover]:text-accent [&_span]:text-parchment/30 [&_svg]:hidden">
                {{ $campanhas->links() }}
            </div>
        @endif
    </div>

    {{--
        Modal de exclusão nativo do Livewire: em vez de disparar um evento pro
        <x-modal-confirm> (que usa Alpine + <form> POST comum), aqui o estado mora
        direto no componente PHP ($confirmandoExclusaoId). O @if abaixo já entra/sai
        do DOM conforme esse estado muda -- sem precisar de x-show nem JS extra.
    --}}
    @if ($confirmandoExclusaoId)
        <div wire:click.self="cancelarExclusao"
             class="fixed inset-0 z-[100] flex items-center justify-center bg-black/75 p-4">
            <div class="w-full max-w-sm rounded border border-accent/30 bg-[#14141c] p-7 shadow-2xl">
                <div class="mb-3 font-heading text-base text-gold-light">Excluir Campanha</div>
                <p class="mb-6 text-[.95rem] leading-relaxed text-parchment/60">
                    Tem certeza que deseja excluir <strong class="text-parchment">{{ $confirmandoExclusaoNome }}</strong>?
                    Esta ação removerá permanentemente todos os dados da campanha.
                </p>
                <div class="flex justify-end gap-3">
                    <button type="button" wire:click="cancelarExclusao"
                        class="rounded border border-white/15 px-4 py-2 font-heading text-[.66rem] uppercase tracking-wider text-parchment/50 transition-colors hover:text-parchment">
                        Cancelar
                    </button>
                    <button type="button" wire:click="excluir"
                        class="rounded border border-ember/50 bg-gradient-to-br from-ember-dark via-ember to-ember-dark px-4 py-2 font-heading text-[.66rem] uppercase tracking-wider text-parchment transition-all hover:brightness-110">
                        Sim, excluir
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>