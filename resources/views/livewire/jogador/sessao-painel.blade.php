<div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
    <div class="mb-4 font-heading text-[.75rem] uppercase tracking-wider text-gold/60">Sessões</div>

    @if ($sessaoAberta)
        <div class="mb-4 rounded border border-accent/25 bg-accent/5 p-3.5">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[.9rem] text-parchment/80">{{ $sessaoAberta->nome }}</span>
                <x-status-badge :status="$sessaoAberta->status" />
            </div>

            <a href="{{ route('jogador.campanhas.sessoes.mesa', [$campanha, $sessaoAberta]) }}"
                class="mt-3 block w-full rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-2 text-center font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] no-underline transition-all hover:brightness-110">
                Ir para a Mesa
            </a>
        </div>
    @else
        <p class="mb-4 text-[.85rem] italic text-parchment/30">O mestre ainda não abriu nenhuma sessão.</p>
    @endif

    @if ($historico->isNotEmpty())
        <div class="border-t border-white/5 pt-3">
            <span class="text-[.7rem] uppercase tracking-wider text-parchment/25">Anteriores</span>
            @foreach ($historico as $sessao)
                <div wire:key="historico-{{ $sessao->id }}" class="border-b border-white/5 py-2.5 last:border-0">
                    <div class="text-[.85rem] text-parchment/60">{{ $sessao->nome }}</div>
                    <div class="text-[.75rem] text-parchment/30">{{ $sessao->created_at->diffForHumans() }}</div>
                </div>
            @endforeach
        </div>
    @endif
</div>
