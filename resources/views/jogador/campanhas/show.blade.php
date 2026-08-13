<x-layouts.app title="{{ $campanha->nome }} — RPG D20" perfil="jogador">

    <x-slot:nav>
        @include('jogador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',       'route' => 'jogador.painel'],
        ['label' => 'Campanhas',    'route' => 'jogador.campanhas.index'],
        ['label' => $campanha->nome, 'route' => null],
    ]" />

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    @php
        $statusCores = [
            'ativa'     => 'border-emerald-600/25 bg-emerald-600/10 text-emerald-300',
            'pausada'   => 'border-gold/25 bg-gold/10 text-gold',
            'encerrada' => 'border-white/10 bg-white/5 text-parchment/40',
        ];
    @endphp

    {{-- hero --}}
    <div class="relative mb-8 overflow-hidden rounded border border-accent/20 bg-ink/60 p-8 backdrop-blur-sm">
        <span class="pointer-events-none absolute left-2 top-2 h-3.5 w-3.5 border-l border-t border-[rgb(var(--accent-light))]/40"></span>
        <span class="pointer-events-none absolute bottom-2 right-2 h-3.5 w-3.5 border-b border-r border-[rgb(var(--accent-light))]/40"></span>

        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="mb-2 flex items-center gap-3">
                    <h1 class="font-heading text-2xl tracking-wide text-parchment">{{ $campanha->nome }}</h1>
                    <span class="rounded-full border px-3 py-1 font-heading text-[.6rem] uppercase tracking-wider {{ $statusCores[$campanha->status] ?? $statusCores['encerrada'] }}">
                        {{ ucfirst($campanha->status) }}
                    </span>
                </div>
                <p class="text-parchment/40">{{ $campanha->sistema->nome }} · Mestre: {{ $campanha->mestre->user->name ?? '—' }}</p>
            </div>

            <button type="button" x-data="{}"
                @click="$dispatch('confirm-delete', {
                    action: '{{ route('jogador.campanhas.sair', $campanha) }}',
                    nome: '{{ addslashes($campanha->nome) }}'
                })"
                class="rounded border border-ember/40 px-4 py-2 font-heading text-[.68rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                Sair da Campanha
            </button>
        </div>

        @if ($campanha->descricao)
            <p class="mt-5 max-w-2xl leading-relaxed text-parchment/55">{{ $campanha->descricao }}</p>
        @endif
    </div>

    {{-- conteúdo --}}
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">

        {{-- participantes --}}
        <div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
            <div class="mb-4 font-heading text-[.75rem] uppercase tracking-wider text-gold/60">Participantes</div>
            @forelse ($campanha->jogadores as $jogadorDaMesa)
                <div class="flex items-center gap-2.5 border-b border-white/5 py-2.5 last:border-0">
                    <div class="flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-full border border-accent/25 bg-accent/10 text-[.7rem] font-heading text-accent">
                        {{ strtoupper(substr($jogadorDaMesa->user->name ?? '?', 0, 1)) }}
                    </div>
                    <span class="text-[.9rem] text-parchment/70">{{ $jogadorDaMesa->user->name ?? 'Jogador' }}</span>
                </div>
            @empty
                <p class="py-3 text-[.85rem] italic text-parchment/30">Nenhum outro participante ainda.</p>
            @endforelse
        </div>

        {{-- sessões recentes --}}
        <div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
            <div class="mb-4 font-heading text-[.75rem] uppercase tracking-wider text-gold/60">Sessões Recentes</div>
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

        {{-- notas visíveis pra jogadores --}}
        <div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
            <div class="mb-4 font-heading text-[.75rem] uppercase tracking-wider text-gold/60">Notas do Mestre</div>
            @forelse ($notas as $nota)
                <div class="border-b border-white/5 py-2.5 last:border-0">
                    <div class="text-[.9rem] text-parchment/70">{{ $nota->titulo }}</div>
                    <div class="mt-0.5 text-[.8rem] text-parchment/35">
                        {{ Str::limit(strip_tags($nota->conteudo), 80) }}
                    </div>
                </div>
            @empty
                <p class="py-3 text-[.85rem] italic text-parchment/30">Nenhuma nota compartilhada ainda.</p>
            @endforelse
        </div>
    </div>

    <x-modal-confirm title="Sair da Campanha" confirm-label="Sim, sair">
        Tem certeza que deseja sair de <strong class="text-parchment" x-text="nome"></strong>?
        Você pode voltar depois usando o código de convite novamente.
    </x-modal-confirm>

</x-layouts.app>
