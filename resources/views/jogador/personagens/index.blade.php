<x-layouts.app title="Meus Personagens — RPG D20" perfil="jogador">

    <x-slot:nav>
        @include('jogador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',       'route' => 'jogador.painel'],
        ['label' => 'Personagens',  'route' => null],
    ]" />

    <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Meus Personagens
            </h1>
            <p class="mt-1 text-parchment/40">Fichas que você pode levar pra qualquer campanha do mesmo sistema.</p>
        </div>
        <x-btn-primary href="{{ route('jogador.personagens.create') }}">
            + Novo Personagem
        </x-btn-primary>
    </div>

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    @if ($fichas->isEmpty())
        <div class="rounded border border-dashed border-parchment/10 py-16 text-center">
            <svg class="mx-auto mb-4 h-10 w-10" viewBox="0 0 32 32" fill="none" stroke="#C9A84C" stroke-width="1.4">
                <circle cx="16" cy="11" r="6"/><path d="M4 30c0-6.6 5.4-12 12-12s12 5.4 12 12"/>
            </svg>
            <div class="mb-1 font-heading text-lg text-parchment/70">Nenhum personagem ainda</div>
            <p class="mx-auto mb-6 max-w-sm text-parchment/35">Crie uma ficha pra um dos sistemas públicos e leve ela pra qualquer campanha depois.</p>
            <x-btn-primary href="{{ route('jogador.personagens.create') }}">+ Criar Primeiro Personagem</x-btn-primary>
        </div>
    @else
        <div class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4">
            @foreach ($fichas as $ficha)
                <div class="group relative overflow-hidden rounded border border-accent/15 bg-ink/70 p-5 transition-all hover:-translate-y-0.5 hover:border-accent/40 hover:shadow-[0_10px_36px_rgb(var(--accent)/0.12)]">

                    <form method="POST" action="{{ route('jogador.personagens.destroy', $ficha) }}"
                        onsubmit="return confirm('Excluir &quot;{{ addslashes($ficha->nome) }}&quot;? Essa ação não pode ser desfeita.')"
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

                    <a href="{{ route('jogador.personagens.edit', $ficha) }}" class="block no-underline">
                        <div class="mb-3 flex items-center gap-3 pr-6">
                            <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center overflow-hidden rounded border border-accent/25 bg-accent/10"
                                @if ($ficha->imagem) style="background-image: url('{{ \Illuminate\Support\Facades\Storage::url($ficha->imagem) }}'); background-size: cover; background-position: center;" @endif
                            >
                                @unless ($ficha->imagem)
                                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#C9A84C" stroke-width="1.4">
                                        <circle cx="10" cy="7" r="3.5"/><path d="M3 18c0-4 3-7 7-7s7 3 7 7"/>
                                    </svg>
                                @endunless
                            </div>
                            <div class="min-w-0">
                                <div class="truncate font-heading text-[.95rem] text-parchment">{{ $ficha->nome }}</div>
                                <div class="truncate text-[.78rem] italic text-parchment/35">{{ $ficha->sistema->nome }}</div>
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif

</x-layouts.app>
