<div>
    <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Meus Sistemas
            </h1>
            <p class="mt-1 text-parchment/40">
                {{ $sistemas->total() }} {{ Str::plural('sistema', $sistemas->total()) }}
                @if($busca) para "<strong class="text-parchment/60">{{ $busca }}</strong>" @endif
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('criador.sistemas.importar-form') }}"
               class="rounded border border-white/15 px-4 py-2 font-heading text-[.68rem] uppercase tracking-wider text-parchment/60 no-underline transition-colors hover:text-parchment">
                Importar JSON
            </a>
            <x-btn-primary href="{{ route('criador.sistemas.create') }}">
                + Novo Sistema
            </x-btn-primary>
        </div>
    </div>

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif
    @if (session('erro'))
        <x-alert type="error">{{ session('erro') }}</x-alert>
    @endif

    {{-- colaborar via código --}}
    <div class="mb-7 rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
        <div class="mb-3 font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
            Colaborar num Sistema de Outra Pessoa
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <input type="text" wire:model="codigoColaboracao" wire:keydown.enter="colaborar"
                placeholder="Código de colaboração"
                class="flex-1 rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
            <button wire:click="colaborar"
                class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-5 py-2.5 font-heading text-[.68rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                Colaborar
            </button>
        </div>
        @if ($erroColaborar)
            <p class="mt-2 text-[.8rem] text-ember">{{ $erroColaborar }}</p>
        @endif
    </div>

    @if ($sistemasColaborando->isNotEmpty())
        <div class="mb-7">
            <div class="mb-3 font-heading text-[.75rem] uppercase tracking-[.2em] text-accent/50">
                Sistemas em que Colaboro
            </div>
            <div class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4">
                @foreach ($sistemasColaborando as $sistema)
                    <a href="{{ route('criador.sistemas.modulos.index', $sistema) }}" wire:key="colaborando-{{ $sistema->id }}"
                       class="block rounded border border-accent/15 bg-ink/70 p-5 no-underline transition-all hover:-translate-y-0.5 hover:border-accent/40">
                        <div class="truncate font-heading text-[.95rem] text-parchment">{{ $sistema->nome }}</div>
                        <div class="truncate text-[.78rem] text-parchment/35">Dono: {{ $sistema->criador->user->name ?? 'Desconhecido' }}</div>
                        <div class="mt-2 text-[.8rem] text-parchment/35">
                            {{ $sistema->conteudos_count }} {{ Str::plural('item', $sistema->conteudos_count) }} · {{ $sistema->modulos_count }} {{ Str::plural('módulo', $sistema->modulos_count) }}
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <div class="mb-3 font-heading text-[.75rem] uppercase tracking-[.2em] text-accent/50">
        Meus Sistemas (dono)
    </div>

    {{-- busca + filtros --}}
    <div class="mb-7 flex flex-wrap items-center gap-3">
        <div class="relative min-w-[220px] flex-1">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-parchment/30"
                 viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.5">
                <circle cx="6" cy="6" r="4"/><path d="M10 10l2.5 2.5" stroke-linecap="round"/>
            </svg>
            <input
                type="text" wire:model.live.debounce.400ms="busca" autocomplete="off"
                placeholder="Buscar sistemas..."
                class="w-full rounded border border-accent/20 bg-white/[.04] py-2.5 pl-9 pr-3 text-parchment placeholder:text-parchment/25 transition-colors focus:border-accent/40 focus:outline-none focus:ring-2 focus:ring-accent/10"
            >
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ([null => 'Todos', 'publico' => 'Públicos', 'privado' => 'Privados'] as $valor => $label)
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

    {{-- grid --}}
    @if ($sistemas->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <svg class="mx-auto mb-4 h-10 w-10" viewBox="0 0 32 32" fill="none" stroke="#6B9FD4" stroke-width="1.4">
                <circle cx="16" cy="16" r="12"/><path d="M16 10v6l4 3"/>
            </svg>
            <div class="mb-1 font-heading text-lg text-parchment/70">
                {{ $busca || $filtro ? 'Nenhum sistema encontrado' : 'Nenhum sistema ainda' }}
            </div>
            <p class="mx-auto mb-6 max-w-sm text-parchment/35">
                @if($busca)
                    Nenhum sistema com esse nome. Tente outra busca.
                @elseif($filtro)
                    Nenhum sistema {{ $filtro === 'publico' ? 'público' : 'privado' }} ainda.
                @else
                    Crie seu primeiro sistema de RPG pra começar a definir classes, raças e itens.
                @endif
            </p>
            @if($busca || $filtro)
                <button type="button" wire:click="$set('busca', ''); filtrar(null)"
                    class="rounded border border-accent/50 px-5 py-2.5 font-heading text-[.7rem] uppercase tracking-wider text-accent transition-colors hover:bg-accent/10">
                    Limpar filtros
                </button>
            @else
                <x-btn-primary href="{{ route('criador.sistemas.create') }}">+ Criar Primeiro Sistema</x-btn-primary>
            @endif
        </div>
    @else
        <div class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4">
            @foreach ($sistemas as $sistema)
                <div wire:key="sistema-{{ $sistema->id }}"
                     class="group relative overflow-hidden rounded border border-accent/15 bg-ink/70 p-5 transition-all hover:-translate-y-0.5 hover:border-accent/40 hover:shadow-[0_10px_36px_rgb(var(--accent)/0.12)]">

                    <button type="button" title="Excluir"
                        wire:click="confirmarExclusao({{ $sistema->id }}, '{{ addslashes($sistema->nome) }}', {{ $sistema->modulos_count }}, {{ $sistema->conteudos_count }})"
                        class="absolute right-2.5 top-2.5 z-10 flex h-7 w-7 items-center justify-center rounded text-parchment/0 transition-colors group-hover:text-parchment/30 hover:!bg-ember/15 hover:!text-ember">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path d="M2 4h9M4.5 4V2.5h4V4M4 4l.7 6.5h3.6L9 4"/>
                        </svg>
                    </button>

                    <a href="{{ route('criador.sistemas.edit', $sistema) }}" class="block no-underline">
                        <div class="mb-3 flex items-center gap-3 pr-6">
                            <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded border border-accent/25 bg-accent/10">
                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#6B9FD4" stroke-width="1.4">
                                    <rect x="2" y="4" width="16" height="12" rx="1"/><path d="M2 8h16"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <div class="truncate font-heading text-[.95rem] text-parchment">{{ $sistema->nome }}</div>
                                <div class="truncate text-[.78rem] italic text-parchment/35">
                                    {{ $sistema->sistemaBase?->nome ? "Baseado em: {$sistema->sistemaBase->nome}" : 'Sistema original' }}
                                </div>
                            </div>
                        </div>

                        @if ($sistema->modulos->isNotEmpty())
                            <div class="mb-3 flex flex-wrap gap-1.5">
                                @foreach ($sistema->modulos->take(5) as $modulo)
                                    <span class="rounded-full border border-accent/20 bg-accent/10 px-2.5 py-0.5 font-heading text-[.56rem] uppercase tracking-wider text-accent/80">
                                        {{ $modulo->nome }}
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        <div class="flex items-center justify-between text-[.8rem] text-parchment/35">
                            <span>{{ $sistema->conteudos_count }} {{ Str::plural('item', $sistema->conteudos_count) }} · {{ $sistema->modulos_count }} {{ Str::plural('módulo', $sistema->modulos_count) }}</span>
                            <span @class([
                                'rounded-full border px-2.5 py-0.5 font-heading text-[.58rem] uppercase tracking-wider',
                                'border-emerald-600/25 bg-emerald-600/10 text-emerald-300' => $sistema->publico,
                                'border-accent/20 bg-accent/[.06] text-accent/70' => ! $sistema->publico,
                            ])>
                                {{ $sistema->publico ? 'Público' : 'Privado' }}
                            </span>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>

        <div class="mt-8 flex justify-center [&_a]:rounded [&_a]:px-3 [&_a]:py-1.5 [&_a]:text-parchment/60 [&_a]:no-underline [&_a:hover]:bg-accent/10 [&_a:hover]:text-accent [&_span]:text-parchment/30 [&_svg]:hidden">
            {{ $sistemas->links() }}
        </div>
    @endif

    @if ($confirmandoExclusaoId)
        <div wire:click.self="cancelarExclusao"
             class="fixed inset-0 z-[100] flex items-center justify-center bg-black/75 p-4">
            <div class="w-full max-w-sm rounded border border-accent/30 bg-[#14141c] p-7 shadow-2xl">
                <div class="mb-3 font-heading text-base text-[rgb(var(--accent-light))]">Excluir Sistema</div>
                <p class="mb-3 text-[.95rem] leading-relaxed text-parchment/60">
                    Tem certeza que deseja excluir <strong class="text-parchment">{{ $confirmandoExclusaoNome }}</strong>?
                </p>
                @if ($confirmandoExclusaoModulos > 0 || $confirmandoExclusaoItens > 0)
                    <p class="mb-6 rounded border border-ember/30 bg-ember/10 px-3 py-2 text-[.82rem] leading-relaxed text-ember/90">
                        Isso também vai excluir permanentemente
                        <strong>{{ $confirmandoExclusaoModulos }} {{ Str::plural('módulo', $confirmandoExclusaoModulos) }}</strong>
                        e
                        <strong>{{ $confirmandoExclusaoItens }} {{ Str::plural('item', $confirmandoExclusaoItens) }}</strong>
                        de catálogo cadastrados nele. Essa ação não pode ser desfeita.
                    </p>
                @else
                    <p class="mb-6 text-[.82rem] text-parchment/40">Essa ação não pode ser desfeita.</p>
                @endif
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
