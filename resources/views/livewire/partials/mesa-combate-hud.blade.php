{{--
    Barra "Rodada N" (rastreador de turno) -- só aparece com combate
    ativo. Fica num arquivo próprio só por organização (igual outras
    partials em resources/views/livewire/partials/), incluída uma vez
    em mesa-virtual-board.blade.php, acima do tabuleiro. Variáveis
    ($mesa, $ordemIniciativa, $papel) vêm do escopo de quem inclui,
    @include do Blade compartilha isso automaticamente.
--}}
@if ($mesa->combate_ativo)
    <div class="mb-4 flex flex-wrap items-center gap-3 rounded border border-ember/30 bg-ink/60 p-3 backdrop-blur-sm">
        <span class="shrink-0 font-heading text-[.7rem] uppercase tracking-wider text-ember">
            Rodada {{ $mesa->combate_rodada }}
        </span>

        <div class="flex flex-1 flex-wrap items-center gap-2 overflow-x-auto">
            @forelse ($ordemIniciativa as $combatente)
                <div wire:key="turno-{{ $combatente->id }}"
                    class="flex items-center gap-1.5 whitespace-nowrap rounded-full border px-3 py-1 text-[.75rem] {{ $combatente->id === $mesa->combate_turno_token_id ? 'border-ember bg-ember/20 text-parchment' : 'border-white/10 text-parchment/50' }}">
                    <span class="h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $combatente->cor }}"></span>
                    {{ $combatente->nome }}
                    <span class="text-parchment/30">{{ $combatente->iniciativa }}</span>
                </div>
            @empty
                <span class="text-[.78rem] italic text-parchment/30">Ninguém na iniciativa -- clique em "Iniciativa" pra adicionar.</span>
            @endforelse
        </div>

        @if ($papel === 'mestre')
            <div class="flex shrink-0 items-center gap-1.5">
                <button type="button" wire:click="voltarTurno" title="Turno anterior"
                    class="flex h-7 w-7 items-center justify-center rounded border border-white/10 text-parchment/60 transition-colors hover:border-white/20 hover:text-parchment/90">
                    ‹
                </button>
                <button type="button" wire:click="avancarTurno"
                    class="rounded border border-ember/50 bg-gradient-to-br from-ember/70 via-ember to-ember/70 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-ink transition-all hover:brightness-110">
                    Próximo turno ›
                </button>
            </div>
        @endif
    </div>
@endif
