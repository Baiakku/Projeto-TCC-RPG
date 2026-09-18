<x-layouts.app title="Explorar Estruturas — RPG D20" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',                'route' => 'mestre.painel'],
        ['label' => 'Explorar Estruturas',   'route' => null],
    ]" />

    <div class="mb-7">
        <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
            Explorar Estruturas
        </h1>
        <p class="mt-1 text-parchment/40">
            Pedaços de mapa que outros mestres compartilharam com a comunidade -- carimbe qualquer um deles direto na mesa de uma sessão sua.
        </p>
    </div>

    @if ($estruturas->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <svg class="mx-auto mb-4 h-10 w-10" viewBox="0 0 32 32" fill="none" stroke="#C9A84C" stroke-width="1.4">
                <circle cx="16" cy="16" r="12"/><path d="M16 10v6l4 3"/>
            </svg>
            <div class="mb-1 font-heading text-lg text-parchment/70">Nenhuma estrutura compartilhada ainda</div>
            <p class="mx-auto max-w-sm text-parchment/35">
                Quando outro mestre marcar uma estrutura como "Comunidade", ela aparece aqui.
            </p>
        </div>
    @else
        <div class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4">
            @foreach ($estruturas as $estrutura)
                <div class="rounded border border-accent/15 bg-ink/70 p-5">
                    <div class="mb-3 flex items-center gap-3">
                        <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded border border-accent/25 bg-accent/10">
                            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#C9A84C" stroke-width="1.4">
                                <rect x="3" y="8" width="6" height="10" rx="1"/><rect x="11" y="2" width="6" height="16" rx="1"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <div class="truncate font-heading text-[.95rem] text-parchment">{{ $estrutura->nome }}</div>
                            <div class="truncate text-[.78rem] italic text-parchment/35">
                                por {{ $estrutura->mestre->user->name ?? '?' }}
                            </div>
                        </div>
                    </div>

                    @if ($estrutura->descricao)
                        <p class="mb-3 line-clamp-2 text-[.82rem] text-parchment/45">{{ $estrutura->descricao }}</p>
                    @endif

                    <div class="text-[.8rem] text-parchment/35">
                        {{ ucfirst(str_replace('_', ' ', $estrutura->grid_tipo)) }} · {{ $estrutura->paredes_count }} {{ Str::plural('segmento', $estrutura->paredes_count) }}
                    </div>

                    <p class="mt-3 text-[.72rem] italic text-parchment/25">
                        Pra usar, abra a mesa de uma sessão sua e clique em "Estruturas" -- essa vai estar na lista de estruturas da comunidade.
                    </p>
                </div>
            @endforeach
        </div>
    @endif

</x-layouts.app>
