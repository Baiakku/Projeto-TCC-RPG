<x-layouts.app title="Minhas Estruturas — RPG D20" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',      'route' => 'mestre.painel'],
        ['label' => 'Estruturas',  'route' => null],
    ]" />

    <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Minhas Estruturas
            </h1>
            <p class="mt-1 text-parchment/40">
                Pedaços de mapa prontos (paredes, portas, janelas) pra carimbar em qualquer ponto da mesa de uma sessão -- sem substituir o que já está lá.
            </p>
        </div>
        <x-btn-primary href="{{ route('mestre.estruturas.create') }}">
            + Nova Estrutura
        </x-btn-primary>
    </div>

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    @if ($estruturas->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <svg class="mx-auto mb-4 h-10 w-10" viewBox="0 0 32 32" fill="none" stroke="#C9A84C" stroke-width="1.4">
                <rect x="5" y="12" width="9" height="16" rx="1"/><rect x="17" y="4" width="9" height="24" rx="1"/>
            </svg>
            <div class="mb-1 font-heading text-lg text-parchment/70">Nenhuma estrutura ainda</div>
            <p class="mx-auto mb-6 max-w-sm text-parchment/35">
                Monte um pedaço de mapa reutilizável (uma casa, um corredor, uma sala com porta) e depois carimbe ele em qualquer sessão sua, quantas vezes quiser.
            </p>
            <x-btn-primary href="{{ route('mestre.estruturas.create') }}">+ Criar Primeira Estrutura</x-btn-primary>
        </div>
    @else
        <div class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4">
            @foreach ($estruturas as $estrutura)
                <div class="group relative overflow-hidden rounded border border-accent/15 bg-ink/70 p-5 transition-all hover:-translate-y-0.5 hover:border-accent/40 hover:shadow-[0_10px_36px_rgb(var(--accent)/0.12)]">

                    <form method="POST" action="{{ route('mestre.estruturas.destroy', $estrutura) }}"
                        onsubmit="return confirm('Excluir a estrutura &quot;{{ addslashes($estrutura->nome) }}&quot;?')"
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

                    <a href="{{ route('mestre.estruturas.edit', $estrutura) }}" class="block no-underline">
                        <div class="mb-3 flex items-center gap-3 pr-6">
                            <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded border border-accent/25 bg-accent/10">
                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#C9A84C" stroke-width="1.4">
                                    <rect x="3" y="8" width="6" height="10" rx="1"/><rect x="11" y="2" width="6" height="16" rx="1"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <div class="truncate font-heading text-[.95rem] text-parchment">{{ $estrutura->nome }}</div>
                                <div class="truncate text-[.78rem] italic text-parchment/35">
                                    {{ ucfirst(str_replace('_', ' ', $estrutura->grid_tipo)) }}
                                </div>
                            </div>
                        </div>

                        @if ($estrutura->descricao)
                            <p class="mb-3 line-clamp-2 text-[.82rem] text-parchment/45">{{ $estrutura->descricao }}</p>
                        @endif

                        <div class="flex items-center justify-between text-[.8rem] text-parchment/35">
                            <span>{{ $estrutura->paredes_count }} {{ Str::plural('segmento', $estrutura->paredes_count) }}</span>
                            <span @class([
                                'rounded-full border px-2.5 py-0.5 font-heading text-[.58rem] uppercase tracking-wider',
                                'border-emerald-600/25 bg-emerald-600/10 text-emerald-300' => $estrutura->publico,
                                'border-accent/20 bg-accent/[.06] text-accent/70' => ! $estrutura->publico,
                            ])>
                                {{ $estrutura->publico ? 'Comunidade' : 'Privado' }}
                            </span>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif

</x-layouts.app>
