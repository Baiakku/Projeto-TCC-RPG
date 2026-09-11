<x-layouts.app title="Meus Layouts — RPG D20" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',  'route' => 'mestre.painel'],
        ['label' => 'Layouts', 'route' => null],
    ]" />

    <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Meus Layouts
            </h1>
            <p class="mt-1 text-parchment/40">
                Mapas prontos pra carregar em qualquer sessão -- monte uma vez, use em qualquer campanha depois.
            </p>
        </div>
        <x-btn-primary href="{{ route('mestre.layouts.create') }}">
            + Novo Layout
        </x-btn-primary>
    </div>

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif
    @if (session('erro'))
        <x-alert type="error">{{ session('erro') }}</x-alert>
    @endif

    @if ($layouts->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <svg class="mx-auto mb-4 h-10 w-10" viewBox="0 0 32 32" fill="none" stroke="#C9A84C" stroke-width="1.4">
                <rect x="4" y="4" width="24" height="24" rx="2"/><path d="M4 13h24M13 13v15"/>
            </svg>
            <div class="mb-1 font-heading text-lg text-parchment/70">Nenhum layout ainda</div>
            <p class="mx-auto mb-6 max-w-sm text-parchment/35">
                Crie um mapa (fundo, grade, paredes e salas) sem precisar de uma campanha -- depois é só carregar ele na mesa de qualquer sessão.
            </p>
            <x-btn-primary href="{{ route('mestre.layouts.create') }}">+ Criar Primeiro Layout</x-btn-primary>
        </div>
    @else
        <div class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4">
            @foreach ($layouts as $layout)
                <div class="group relative overflow-hidden rounded border border-accent/15 bg-ink/70 p-5 transition-all hover:-translate-y-0.5 hover:border-accent/40 hover:shadow-[0_10px_36px_rgb(var(--accent)/0.12)]">

                    <form method="POST" action="{{ route('mestre.layouts.destroy', $layout) }}"
                        onsubmit="return confirm('Excluir o layout &quot;{{ addslashes($layout->nome) }}&quot;?')"
                        class="absolute right-2.5 top-2.5 z-10">
                        @csrf
                        @method('DELETE')
                        <button type="submit" title="Excluir"
                            class="flex h-7 w-7 items-center justify-center rounded text-parchment/0 transition-colors group-hover:text-parchment/30 hover:!bg-ember/15 hover:!text-ember">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M2 4h9M4.5 4V2.5h4V4M4 4l.7 6.5h3.6L9 4"/>
                            </svg>
                        </button>
                    </form>

                    <a href="{{ route('mestre.layouts.edit', $layout) }}" class="block no-underline">
                        <div class="mb-3 flex items-center gap-3 pr-6">
                            <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded border border-accent/25 bg-accent/10">
                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#C9A84C" stroke-width="1.4">
                                    <rect x="2" y="2" width="16" height="16" rx="1"/><path d="M2 8h16M8 8v10"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <div class="truncate font-heading text-[.95rem] text-parchment">{{ $layout->nome }}</div>
                                <div class="truncate text-[.78rem] italic text-parchment/35">
                                    {{ ucfirst(str_replace('_', ' ', $layout->grid_tipo)) }}
                                </div>
                            </div>
                        </div>

                        @if ($layout->descricao)
                            <p class="mb-3 line-clamp-2 text-[.82rem] text-parchment/45">{{ $layout->descricao }}</p>
                        @endif

                        <div class="flex items-center justify-between text-[.8rem] text-parchment/35">
                            <span>{{ $layout->paredes_count }} {{ Str::plural('parede', $layout->paredes_count) }} · {{ $layout->grupos_count }} {{ Str::plural('sala', $layout->grupos_count) }}</span>
                            <span @class([
                                'rounded-full border px-2.5 py-0.5 font-heading text-[.58rem] uppercase tracking-wider',
                                'border-emerald-600/25 bg-emerald-600/10 text-emerald-300' => $layout->publico,
                                'border-accent/20 bg-accent/[.06] text-accent/70' => ! $layout->publico,
                            ])>
                                {{ $layout->publico ? 'Comunidade' : 'Privado' }}
                            </span>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif

</x-layouts.app>
