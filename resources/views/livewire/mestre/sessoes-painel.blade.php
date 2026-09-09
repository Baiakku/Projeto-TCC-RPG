<div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
    <div class="mb-4 flex items-center justify-between">
        <span class="font-heading text-[.75rem] uppercase tracking-wider text-gold/60">Sessões</span>

        @unless ($temSessaoAberta)
            <button type="button" wire:click="abrirSessao"
                class="rounded border border-accent/40 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-accent transition-colors hover:bg-accent/10">
                + Abrir Sessão
            </button>
        @endunless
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
            @elseif ($sessao->status !== \App\Models\Sessao::STATUS_ENCERRADO)
                <p class="mt-2 text-[.75rem] italic text-parchment/25">Ninguém confirmou presença ainda.</p>
            @endif

            @if ($sessao->status === \App\Models\Sessao::STATUS_AGUARDANDO)
                <div class="mt-2.5 flex gap-2">
                    <button type="button" wire:click="iniciarSessao({{ $sessao->id }})"
                        class="rounded border border-emerald-600/40 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-emerald-300 transition-colors hover:bg-emerald-600/10">
                        Iniciar
                    </button>
                    <button type="button" wire:click="encerrarSessao({{ $sessao->id }})"
                        wire:confirm="Cancelar essa sessão?"
                        class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-parchment/40 transition-colors hover:text-parchment/70">
                        Cancelar
                    </button>
                </div>
            @elseif ($sessao->status === \App\Models\Sessao::STATUS_EM_ANDAMENTO)
                <div class="mt-2.5">
                    <button type="button" wire:click="encerrarSessao({{ $sessao->id }})"
                        wire:confirm="Encerrar essa sessão?"
                        class="rounded border border-ember/40 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                        Encerrar Sessão
                    </button>
                </div>
            @endif
        </div>
    @empty
        <p class="py-3 text-[.85rem] italic text-parchment/30">Nenhuma sessão realizada ainda.</p>
    @endforelse
</div>
