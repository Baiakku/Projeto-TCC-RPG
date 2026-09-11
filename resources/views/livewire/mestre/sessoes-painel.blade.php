<div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
    <div class="mb-4 flex items-center justify-between">
        <span class="font-heading text-[.75rem] uppercase tracking-wider text-gold/60">Sessões</span>

        @if ($sessaoAtiva)
            <a href="{{ route('mestre.campanhas.sessoes.mesa', [$campanha, $sessaoAtiva]) }}"
                class="rounded border border-accent/40 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-accent no-underline transition-colors hover:bg-accent/10">
                Ir para a Mesa
            </a>
        @else
            <button type="button" wire:click="prepararSessao"
                class="rounded border border-accent/40 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-accent transition-colors hover:bg-accent/10">
                + Preparar Sessão
            </button>
        @endif
    </div>

    @forelse ($sessoes as $sessao)
        <div wire:key="sessao-{{ $sessao->id }}" class="border-b border-white/5 py-3 last:border-0">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[.9rem] text-parchment/70">{{ $sessao->nome }}</span>
                <x-status-badge :status="$sessao->status" />
            </div>

            <div class="mt-1 text-[.75rem] text-parchment/35">
                @if ($sessao->comecou_em)
                    Começou {{ $sessao->comecou_em->diffForHumans() }}
                @else
                    Criada {{ $sessao->created_at->diffForHumans() }}
                @endif
            </div>

            @if ($sessao->participantes->isNotEmpty())
                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                    @foreach ($sessao->participantes as $participante)
                        <span class="rounded-full border border-accent/25 bg-accent/10 px-2 py-0.5 text-[.7rem] text-accent"
                            title="{{ $participante->jogador->user->name ?? 'Jogador' }}">
                            {{ $participante->jogador->user->name ?? 'Jogador' }}
                        </span>
                    @endforeach
                </div>
            @endif
        </div>
    @empty
        <p class="py-3 text-[.85rem] italic text-parchment/30">Nenhuma sessão realizada ainda.</p>
    @endforelse
</div>
