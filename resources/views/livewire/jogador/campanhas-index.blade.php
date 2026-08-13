<div>
    <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Minhas Campanhas
            </h1>
            <p class="mt-1 text-parchment/40">
                {{ $campanhas->count() }} {{ Str::plural('campanha', $campanhas->count()) }}
            </p>
        </div>
    </div>

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    {{-- entrar via código --}}
    <div class="mb-7 rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
        <div class="mb-3 font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
            Entrar em uma Campanha
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <input type="text" wire:model="codigoConvite" wire:keydown.enter="entrar"
                placeholder="Código de convite"
                class="flex-1 rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
            <button wire:click="entrar"
                class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-5 py-2.5 font-heading text-[.68rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                Entrar
            </button>
        </div>
        @if ($erroEntrar)
            <p class="mt-2 text-[.8rem] text-red-400">{{ $erroEntrar }}</p>
        @endif
        <p class="mt-2 text-[.78rem] text-parchment/30">Peça o código de convite ao seu mestre.</p>
    </div>

    <div class="mb-7">
        <div class="relative max-w-sm">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-parchment/30"
                 viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.5">
                <circle cx="6" cy="6" r="4"/><path d="M10 10l2.5 2.5" stroke-linecap="round"/>
            </svg>
            <input
                type="text" wire:model.live.debounce.300ms="busca" autocomplete="off"
                placeholder="Buscar campanhas..."
                class="w-full rounded border border-accent/20 bg-white/[.04] py-2 pl-9 pr-3 text-parchment placeholder:text-parchment/25 transition-colors focus:border-accent/40 focus:outline-none focus:ring-2 focus:ring-accent/10"
            >
        </div>
    </div>

    @if ($campanhas->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <div class="mb-1 font-heading text-lg text-parchment/70">
                {{ $busca ? 'Nenhuma campanha encontrada' : 'Você ainda não está em nenhuma campanha' }}
            </div>
            <p class="mx-auto max-w-sm text-parchment/35">
                @if ($busca)
                    Tente outra busca.
                @else
                    Peça um código de convite ao seu mestre e use o campo acima pra entrar.
                @endif
            </p>
        </div>
    @else
        <div class="flex flex-col gap-3">
            @foreach ($campanhas as $campanha)
                @php
                    $statusCores = [
                        'ativa'     => 'border-emerald-600/25 bg-emerald-600/10 text-emerald-300',
                        'pausada'   => 'border-gold/25 bg-gold/10 text-gold',
                        'encerrada' => 'border-white/10 bg-white/5 text-parchment/40',
                    ];
                @endphp
                <a href="{{ route('jogador.campanhas.show', $campanha) }}"
                   class="flex items-center gap-5 rounded border border-accent/12 bg-ink/65 p-4 no-underline backdrop-blur-sm transition-all hover:border-accent/35 hover:shadow-[0_4px_20px_rgb(var(--accent)/0.1)]">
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
                    <span class="rounded-full border px-3 py-1 font-heading text-[.6rem] uppercase tracking-wider {{ $statusCores[$campanha->status] ?? $statusCores['encerrada'] }}">
                        {{ ucfirst($campanha->status) }}
                    </span>
                </a>
            @endforeach
        </div>
    @endif
</div>
