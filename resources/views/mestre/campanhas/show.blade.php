<x-layouts.app title="{{ $campanha->nome }} — RPG D20" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',    'route' => 'mestre.painel'],
        ['label' => 'Campanhas', 'route' => 'mestre.campanhas.index'],
        ['label' => $campanha->nome, 'route' => null],
    ]" />

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    {{-- hero --}}
    <div
        x-data="{ copiado: false }"
        class="relative mb-8 overflow-hidden rounded border border-accent/20 bg-ink/60 p-8 backdrop-blur-sm"
    >
        <span class="pointer-events-none absolute left-2 top-2 h-3.5 w-3.5 border-l border-t border-gold/40"></span>
        <span class="pointer-events-none absolute bottom-2 right-2 h-3.5 w-3.5 border-b border-r border-gold/40"></span>

        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="mb-2 flex items-center gap-3">
                    <h1 class="font-heading text-2xl tracking-wide text-parchment">{{ $campanha->nome }}</h1>
                    <x-status-badge :status="$campanha->status" />
                </div>
                <p class="text-parchment/40">{{ $campanha->sistema->nome }}</p>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('mestre.campanhas.edit', $campanha) }}"
                   class="rounded border border-white/15 px-4 py-2 font-heading text-[.68rem] uppercase tracking-wider text-parchment/60 no-underline transition-colors hover:text-parchment">
                    Editar
                </a>
                <button
                    type="button"
                    @click="$dispatch('confirm-delete', {
                        action: '{{ route('mestre.campanhas.destroy', $campanha) }}',
                        nome: '{{ addslashes($campanha->nome) }}'
                    })"
                    class="rounded border border-ember/40 px-4 py-2 font-heading text-[.68rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10"
                >
                    Excluir
                </button>
            </div>
        </div>

        @if ($campanha->descricao)
            <p class="mt-5 max-w-2xl leading-relaxed text-parchment/55">{{ $campanha->descricao }}</p>
        @endif

        <div class="mt-6 flex flex-wrap items-center gap-6 border-t border-white/5 pt-5 text-[.85rem] text-parchment/40">
            <div class="flex items-center gap-2">
                Código:
                <code class="rounded border border-white/10 bg-white/[.03] px-2 py-0.5 font-heading tracking-[.15em] text-gold-light">
                    {{ $campanha->codigo }}
                </code>
                <button
                    type="button"
                    @click="navigator.clipboard.writeText('{{ $campanha->codigo }}'); copiado = true; setTimeout(() => copiado = false, 1500)"
                    class="text-parchment/40 transition-colors hover:text-parchment"
                    title="Copiar código"
                >
                    <svg x-show="!copiado" class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="5" y="5" width="9" height="9" rx="1"/><path d="M3 11V3a1 1 0 011-1h8"/></svg>
                    <svg x-show="copiado" x-cloak class="h-3.5 w-3.5 text-emerald-400" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 8l3.5 3.5L13 5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            </div>
            <span>{{ $campanha->jogadores_count }} {{ Str::plural('jogador', $campanha->jogadores_count) }}</span>
            <span>Criada {{ $campanha->created_at->diffForHumans() }}</span>
        </div>
    </div>

    {{-- conteúdo --}}
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">

        {{-- jogadores --}}
        <div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
            <div class="mb-4 flex items-center justify-between">
                <span class="font-heading text-[.75rem] uppercase tracking-wider text-gold/60">Jogadores</span>
            </div>
            @forelse ($campanha->jogadores as $jogador)
                <div class="flex items-center gap-2.5 border-b border-white/5 py-2.5 last:border-0">
                    <div class="flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-full border border-accent/25 bg-accent/10 text-[.7rem] font-heading text-accent">
                        {{ strtoupper(substr($jogador->user->name ?? '?', 0, 1)) }}
                    </div>
                    <span class="text-[.9rem] text-parchment/70">{{ $jogador->user->name ?? 'Jogador' }}</span>
                </div>
            @empty
                <p class="py-3 text-[.85rem] italic text-parchment/30">Nenhum jogador ainda. Compartilhe o código de convite!</p>
            @endforelse
        </div>

        {{-- sessões recentes --}}
        <div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
            <div class="mb-4 flex items-center justify-between">
                <span class="font-heading text-[.75rem] uppercase tracking-wider text-gold/60">Sessões Recentes</span>
            </div>
            @forelse ($campanha->sessoes as $sessao)
                <div class="border-b border-white/5 py-2.5 last:border-0">
                    <div class="text-[.9rem] text-parchment/70">{{ $sessao->nome }}</div>
                    <div class="text-[.75rem] text-parchment/35">
                        {{ ucfirst(str_replace('_', ' ', $sessao->status)) }}
                        · {{ $sessao->created_at->diffForHumans() }}
                    </div>
                </div>
            @empty
                <p class="py-3 text-[.85rem] italic text-parchment/30">Nenhuma sessão realizada ainda.</p>
            @endforelse
        </div>

        {{-- notas --}}
        <div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
            <div class="mb-4 flex items-center justify-between">
                <span class="font-heading text-[.75rem] uppercase tracking-wider text-gold/60">Notas</span>
                <a href="{{ route('mestre.notas') }}" class="text-[.75rem] text-accent/70 no-underline hover:text-accent">
                    Ver todas
                </a>
            </div>
            @forelse ($campanha->notas as $nota)
                <div class="border-b border-white/5 py-2.5 last:border-0">
                    <div class="text-[.9rem] text-parchment/70">{{ $nota->titulo }}</div>
                    <div class="mt-0.5 text-[.8rem] text-parchment/35">
                        {{ Str::limit(strip_tags($nota->conteudo), 80) }}
                    </div>
                </div>
            @empty
                <p class="py-3 text-[.85rem] italic text-parchment/30">Nenhuma nota registrada ainda.</p>
            @endforelse
        </div>
    </div>

    <x-modal-confirm title="Excluir Campanha" confirm-label="Sim, excluir">
        Tem certeza que deseja excluir <strong class="text-parchment" x-text="nome"></strong>?<br>
        Todos os dados serão perdidos permanentemente: sessões, notas e vínculos com jogadores.
    </x-modal-confirm>

</x-layouts.app>