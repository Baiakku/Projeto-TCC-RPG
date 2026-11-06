<x-layouts.app title="Painel do Jogador — RPG D20" perfil="jogador">

    <x-slot:nav>
        @include('jogador.nav')
    </x-slot:nav>

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    {{-- cabeçalho --}}
    <div class="mb-9 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Bem-vindo, Aventureiro
            </h1>
            <p class="mt-1 italic text-parchment/40">Qual herói você é hoje?</p>
        </div>
        <x-btn-primary href="{{ route('jogador.personagens.create') }}">+ Novo Personagem</x-btn-primary>
    </div>

    {{-- stats --}}
    <div class="mb-9 grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-4">
        <x-stat-card :value="$totalPersonagens" label="Personagens" />
        <x-stat-card :value="$totalCampanhas" label="Campanhas" />
        <x-stat-card :value="$totalSessoesJogadas" label="Sessões Jogadas" />
        <x-stat-card :value="$totalNotas" label="Notas" />
    </div>

    {{-- meus personagens --}}
    <div class="mb-4 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.25em] text-accent/50">
        Meus Personagens
        <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
    </div>

    <div class="mb-9 grid grid-cols-[repeat(auto-fill,minmax(200px,1fr))] gap-4">
        @foreach ($personagens as $ficha)
            @php
                $classe = $ficha->classeAtual();
                $raca   = $ficha->racaAtual();
            @endphp
            <a href="{{ route('jogador.personagens.edit', $ficha) }}"
               class="group relative flex flex-col items-center gap-3 overflow-hidden rounded border border-accent/15 bg-ink/70 p-6 no-underline transition-all hover:-translate-y-1 hover:border-accent/40 hover:shadow-[0_12px_40px_rgb(var(--accent)/0.12)]">
                <span class="pointer-events-none absolute left-1.5 top-1.5 h-3 w-3 border-l border-t border-accent/30 opacity-0 transition-opacity group-hover:opacity-100"></span>
                <span class="pointer-events-none absolute bottom-1.5 right-1.5 h-3 w-3 border-b border-r border-accent/30 opacity-0 transition-opacity group-hover:opacity-100"></span>

                <div class="flex h-[60px] w-[60px] items-center justify-center rounded-full border border-accent/25 bg-accent/10">
                    <svg class="h-7 w-7" viewBox="0 0 28 28" fill="none" stroke="#C9A84C" stroke-width="1.3">
                        <circle cx="14" cy="9" r="4"/><path d="M6 24c0-4.4 3.6-8 8-8s8 3.6 8 8"/>
                    </svg>
                </div>
                <div class="text-center font-heading text-[.95rem] text-parchment">{{ $ficha->nome }}</div>
                <div class="text-center text-[.82rem] text-parchment/40">
                    @if ($classe || $raca)
                        {{ $classe->nome ?? '—' }} · {{ $raca->nome ?? '—' }}
                    @else
                        {{ $ficha->sistema->nome }}
                    @endif
                </div>
                @if ($classe)
                    <div class="font-heading text-[.65rem] uppercase tracking-wider text-accent">
                        Nível {{ $ficha->nivel() }}
                    </div>
                @endif
            </a>
        @endforeach

        <a href="{{ route('jogador.personagens.create') }}"
           class="flex min-h-[170px] flex-col items-center justify-center gap-2 rounded border border-dashed border-accent/20 text-accent/30 no-underline transition-colors hover:border-accent/40 hover:text-accent/50">
            <span class="text-3xl leading-none">+</span>
            <span class="font-heading text-[.75rem] uppercase tracking-wider">Criar Personagem</span>
        </a>
    </div>

    {{-- campanhas em andamento --}}
    <div class="mb-4 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.25em] text-accent/50">
        Campanhas em Andamento
        <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
    </div>

    <div class="flex flex-col gap-3">
        @forelse ($campanhas as $campanha)
            <a href="{{ route('jogador.campanhas.show', $campanha) }}"
               class="flex items-center gap-5 rounded border border-accent/15 bg-ink/65 p-4 no-underline backdrop-blur-sm transition-all hover:border-accent/40 hover:shadow-[0_4px_20px_rgb(var(--accent)/0.1)]">
                <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full border border-accent/20 bg-accent/[.08]">
                    <svg class="h-[18px] w-[18px]" viewBox="0 0 18 18" fill="none" stroke="#C9A84C" stroke-width="1.4">
                        <path d="M2 16V8l7-4 7 4v8"/><path d="M7 16v-5h4v5"/>
                    </svg>
                </div>
                <div class="flex-1">
                    <div class="font-heading text-[.95rem] text-parchment">{{ $campanha->nome }}</div>
                    <div class="mt-0.5 text-[.83rem] text-parchment/40">
                        Mestre: {{ $campanha->mestre->user->name ?? '—' }} ·
                        {{ $campanha->sessoes_count }} {{ Str::plural('sessão', $campanha->sessoes_count) }} ·
                        {{ $campanha->sistema->nome }}
                    </div>
                </div>
                <span class="rounded-full border border-accent/25 bg-accent/10 px-3 py-1 font-heading text-[.6rem] uppercase tracking-wider text-accent">
                    Jogador
                </span>
            </a>
        @empty
            <div class="rounded border border-dashed border-parchment/10 p-8 text-center italic text-parchment/30">
                Você ainda não entrou em nenhuma campanha. Peça o código de convite ao seu mestre!
            </div>
        @endforelse
    </div>

</x-layouts.app>
