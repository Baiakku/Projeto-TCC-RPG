<div>
    <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Explorar Sistemas
            </h1>
            <p class="mt-1 text-parchment/40">
                {{ $sistemas->total() }} {{ Str::plural('sistema público', $sistemas->total()) }} da comunidade
            </p>
        </div>
    </div>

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
            @foreach (['populares' => 'Mais Usados', 'recentes' => 'Recentes', 'nome' => 'A–Z'] as $valor => $label)
                <button type="button" wire:click="ordenarPor('{{ $valor }}')"
                    @class([
                        'rounded-full border px-3.5 py-1.5 font-heading text-[.68rem] uppercase tracking-wider transition-colors',
                        'border-accent/50 bg-accent/15 text-accent' => $ordenar === $valor,
                        'border-white/10 text-parchment/40 hover:border-white/20 hover:text-parchment/70' => $ordenar !== $valor,
                    ])>
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($sistemas->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <div class="mb-1 font-heading text-lg text-parchment/70">
                {{ $busca ? 'Nenhum sistema encontrado' : 'Nenhum sistema público ainda' }}
            </div>
            <p class="mx-auto max-w-sm text-parchment/35">
                @if ($busca)
                    Tente outra busca.
                @else
                    Quando criadores tornarem sistemas públicos, eles aparecem aqui.
                @endif
            </p>
        </div>
    @else
        <div class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4">
            @foreach ($sistemas as $sistema)
                <div class="group relative overflow-hidden rounded border border-accent/15 bg-ink/70 p-5 transition-all hover:-translate-y-0.5 hover:border-accent/40 hover:shadow-[0_10px_36px_rgb(var(--accent)/0.12)]">
                    <span class="pointer-events-none absolute left-1.5 top-1.5 h-3 w-3 border-l border-t border-accent/25 opacity-0 transition-opacity group-hover:opacity-100"></span>
                    <span class="pointer-events-none absolute bottom-1.5 right-1.5 h-3 w-3 border-b border-r border-accent/25 opacity-0 transition-opacity group-hover:opacity-100"></span>

                    <div class="mb-3 flex items-center gap-3">
                        <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded border border-accent/25 bg-accent/10">
                            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#6B9FD4" stroke-width="1.4">
                                <rect x="2" y="4" width="16" height="12" rx="1"/><path d="M2 8h16"/>
                            </svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5">
                                <span class="truncate font-heading text-[.95rem] text-parchment">{{ $sistema->nome }}</span>
                                @if ($sistema->criador_id === $meuCriadorId)
                                    <span class="flex-shrink-0 rounded-full border border-accent/30 bg-accent/10 px-1.5 py-0.5 font-heading text-[.55rem] uppercase tracking-wider text-accent/80">Seu</span>
                                @endif
                            </div>
                            <div class="truncate text-[.78rem] italic text-parchment/35">
                                por {{ $sistema->criador->user->name ?? 'Desconhecido' }}
                            </div>
                        </div>
                    </div>

                    @if ($sistema->sistemaBase?->nome)
                        <div class="mb-2 text-[.75rem] text-parchment/30">Baseado em: {{ $sistema->sistemaBase->nome }}</div>
                    @endif

                    @if ($sistema->descricao)
                        <p class="mb-3 line-clamp-2 text-[.82rem] text-parchment/45">{{ $sistema->descricao }}</p>
                    @endif

                    <div class="mb-4 flex flex-wrap gap-x-3 gap-y-1 text-[.78rem] text-parchment/35">
                        <span>{{ $sistema->modulos_count }} {{ Str::plural('módulo', $sistema->modulos_count) }}</span>
                        <span>{{ $sistema->conteudos_count }} {{ Str::plural('item', $sistema->conteudos_count) }}</span>
                        <span>{{ $sistema->campanhas_count }} {{ Str::plural('mesa', $sistema->campanhas_count) }} usando</span>
                    </div>

                    @if ($sistema->criador_id === $meuCriadorId)
                        <a href="{{ route('criador.sistemas.edit', $sistema) }}"
                           class="block rounded border border-white/15 px-4 py-2 text-center font-heading text-[.65rem] uppercase tracking-wider text-parchment/60 no-underline transition-colors hover:text-parchment">
                            Editar
                        </a>
                    @else
                        <a href="{{ route('criador.sistemas.create', ['base' => $sistema->id]) }}"
                           class="block rounded border border-accent/50 px-4 py-2 text-center font-heading text-[.65rem] uppercase tracking-wider text-accent no-underline transition-colors hover:bg-accent/10">
                            Usar como Base
                        </a>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="mt-8 flex justify-center [&_a]:rounded [&_a]:px-3 [&_a]:py-1.5 [&_a]:text-parchment/60 [&_a]:no-underline [&_a:hover]:bg-accent/10 [&_a:hover]:text-accent [&_span]:text-parchment/30 [&_svg]:hidden">
            {{ $sistemas->links() }}
        </div>
    @endif
</div>
