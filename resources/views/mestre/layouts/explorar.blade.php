<x-layouts.app title="Explorar Layouts — RPG D20" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',            'route' => 'mestre.painel'],
        ['label' => 'Explorar Layouts',  'route' => null],
    ]" />

    <div class="mb-7">
        <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
            Explorar Layouts
        </h1>
        <p class="mt-1 text-parchment/40">
            Mapas que outros mestres compartilharam com a comunidade -- carregue qualquer um deles direto na mesa de uma sessão sua.
        </p>
    </div>

    @if ($layouts->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <svg class="mx-auto mb-4 h-10 w-10" viewBox="0 0 32 32" fill="none" stroke="#C9A84C" stroke-width="1.4">
                <circle cx="16" cy="16" r="12"/><path d="M16 10v6l4 3"/>
            </svg>
            <div class="mb-1 font-heading text-lg text-parchment/70">Nenhum layout compartilhado ainda</div>
            <p class="mx-auto max-w-sm text-parchment/35">
                Quando outro mestre marcar um layout como "Comunidade", ele aparece aqui.
            </p>
        </div>
    @else
        <div class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4">
            @foreach ($layouts as $layout)
                <div class="rounded border border-accent/15 bg-ink/70 p-5">
                    <div class="mb-3 flex items-center gap-3">
                        <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded border border-accent/25 bg-accent/10">
                            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#C9A84C" stroke-width="1.4">
                                <rect x="2" y="2" width="16" height="16" rx="1"/><path d="M2 8h16M8 8v10"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <div class="truncate font-heading text-[.95rem] text-parchment">{{ $layout->nome }}</div>
                            <div class="truncate text-[.78rem] italic text-parchment/35">
                                por {{ $layout->mestre->user->name ?? '?' }}
                            </div>
                        </div>
                    </div>

                    @if ($layout->descricao)
                        <p class="mb-3 line-clamp-2 text-[.82rem] text-parchment/45">{{ $layout->descricao }}</p>
                    @endif

                    <div class="text-[.8rem] text-parchment/35">
                        {{ ucfirst(str_replace('_', ' ', $layout->grid_tipo)) }} · {{ $layout->paredes_count }} {{ Str::plural('parede', $layout->paredes_count) }} · {{ $layout->grupos_count }} {{ Str::plural('sala', $layout->grupos_count) }}
                    </div>

                    <p class="mt-3 text-[.72rem] italic text-parchment/25">
                        Pra usar, abra a mesa de uma sessão sua e clique em "Carregar Layout" -- esse mapa vai estar na lista de layouts da comunidade.
                    </p>
                </div>
            @endforeach
        </div>
    @endif

</x-layouts.app>
