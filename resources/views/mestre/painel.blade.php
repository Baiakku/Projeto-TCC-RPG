<x-layouts.app title="Painel do Mestre — RPG D20" perfil="mestre">

    <x-slot:nav>
        <x-nav-section>Geral</x-nav-section>
        <x-nav-item route="mestre.painel">
            <x-slot:icon>
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="1" y="1" width="6" height="6" rx="1"/><rect x="9" y="1" width="6" height="6" rx="1"/><rect x="1" y="9" width="6" height="6" rx="1"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg>
            </x-slot:icon>
            Painel
        </x-nav-item>

        <x-nav-section>Campanhas</x-nav-section>
        <x-nav-item route="mestre.campanhas.index" route-pattern="mestre.campanhas.*">
            <x-slot:icon>
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 4h12v9a1 1 0 01-1 1H3a1 1 0 01-1-1V4z"/><path d="M5 4V2h6v2"/></svg>
            </x-slot:icon>
            Minhas Campanhas
        </x-nav-item>
        <x-nav-item route="mestre.campanhas.create">
            <x-slot:icon>
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M8 2v12M2 8h12"/></svg>
            </x-slot:icon>
            Nova Campanha
        </x-nav-item>

        <x-nav-section>Conteúdo</x-nav-section>
        <x-nav-item route="mestre.notas">
            <x-slot:icon>
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 5h10M3 9h7M3 13h5"/></svg>
            </x-slot:icon>
            Notas
        </x-nav-item>
    </x-slot:nav>

    {{-- feedback --}}
    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif
    @if (session('erro'))
        <x-alert type="error">{{ session('erro') }}</x-alert>
    @endif

    {{-- cabeçalho --}}
    <div class="mb-9 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-gold-light to-gold bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Salve, Mestre
            </h1>
            <p class="mt-1 italic text-parchment/40">O que você narra hoje?</p>
        </div>
        <x-btn-primary href="{{ route('mestre.campanhas.create') }}">
            + Nova Campanha
        </x-btn-primary>
    </div>

    {{-- stats --}}
    <div class="mb-9 grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-4">
        <x-stat-card :value="$totalCampanhas" label="Campanhas" />
        <x-stat-card :value="$totalJogadores" label="Jogadores" />
        <x-stat-card :value="$totalNotas" label="Notas" />
    </div>

    {{-- campanhas recentes --}}
    <div class="mb-4 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.25em] text-gold/50">
        Campanhas Recentes
        <span class="h-px flex-1 bg-gradient-to-r from-gold/20 to-transparent"></span>
    </div>

    <div class="mb-9 flex flex-col gap-3">
        @forelse ($campanhas as $campanha)
            <a href="{{ route('mestre.campanhas.show', $campanha) }}"
               class="flex items-center gap-5 rounded border border-accent/15 bg-ink/65 p-4 no-underline backdrop-blur-sm transition-all hover:border-accent/40 hover:shadow-[0_4px_24px_rgb(var(--accent)/0.15)]">
                <div class="flex h-[42px] w-[42px] flex-shrink-0 items-center justify-center rounded-full border border-accent/25 bg-accent/10">
                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#C0441A" stroke-width="1.5">
                        <path d="M3 17V6l7-3 7 3v11"/><path d="M8 17v-5h4v5"/>
                    </svg>
                </div>
                <div class="flex-1">
                    <div class="font-heading text-parchment">{{ $campanha->nome }}</div>
                    <div class="mt-0.5 text-[.85rem] text-parchment/40">
                        {{ $campanha->sistema->nome }}
                        · {{ $campanha->jogadores_count }} {{ Str::plural('jogador', $campanha->jogadores_count) }}
                    </div>
                </div>
                <x-status-badge :status="$campanha->status" />
            </a>
        @empty
            <div class="rounded border border-dashed border-parchment/10 p-8 text-center italic text-parchment/30">
                Nenhuma campanha ainda.
                <a href="{{ route('mestre.campanhas.create') }}" class="text-gold no-underline hover:text-gold-light">
                    Crie a primeira!
                </a>
            </div>
        @endforelse
    </div>

    {{-- acesso rápido --}}
    <div class="mb-4 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.25em] text-gold/50">
        Acesso Rápido
        <span class="h-px flex-1 bg-gradient-to-r from-gold/20 to-transparent"></span>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <a href="{{ route('mestre.campanhas.index') }}"
           class="flex items-center gap-3.5 rounded border border-accent/15 bg-ink/65 p-4 no-underline transition-colors hover:border-accent/40">
            <div class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded bg-accent/10">
                <svg class="h-[18px] w-[18px]" viewBox="0 0 18 18" fill="none" stroke="#C0441A" stroke-width="1.5"><rect x="2" y="2" width="14" height="14" rx="1"/><path d="M2 7h14M7 2v14"/></svg>
            </div>
            <div>
                <div class="font-heading text-[.88rem] text-parchment">Campanhas</div>
                <div class="text-[.8rem] text-parchment/40">{{ $totalCampanhas }} no total</div>
            </div>
        </a>

        <a href="{{ route('mestre.notas') }}"
           class="flex items-center gap-3.5 rounded border border-accent/15 bg-ink/65 p-4 no-underline transition-colors hover:border-accent/40">
            <div class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded bg-accent/10">
                <svg class="h-[18px] w-[18px]" viewBox="0 0 18 18" fill="none" stroke="#C0441A" stroke-width="1.5"><path d="M3 5h12M3 9h9M3 13h6"/></svg>
            </div>
            <div>
                <div class="font-heading text-[.88rem] text-parchment">Notas</div>
                <div class="text-[.8rem] text-parchment/40">{{ $totalNotas }} notas de campanha</div>
            </div>
        </a>
    </div>

</x-layouts.app>