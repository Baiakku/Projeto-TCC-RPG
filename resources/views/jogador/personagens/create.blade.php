<x-layouts.app title="Novo Personagem — RPG D20" perfil="jogador">

    <x-slot:nav>
        @include('jogador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',      'route' => 'jogador.painel'],
        ['label' => 'Personagens', 'route' => 'jogador.personagens.index'],
        ['label' => 'Novo',        'route' => null],
    ]" />

    <h1 class="mb-7 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Novo Personagem
        @if ($campanha)
            <span class="text-lg text-parchment/40">para {{ $campanha->nome }}</span>
        @endif
    </h1>

    @if ($errors->any())
        <x-alert type="error">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $erro)
                    <li>{{ $erro }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    <div class="relative max-w-2xl overflow-hidden rounded border border-accent/20 bg-ink/60 p-8 backdrop-blur-sm">
        <span class="pointer-events-none absolute left-2 top-2 h-3.5 w-3.5 border-l border-t border-[rgb(var(--accent-light))]/40"></span>
        <span class="pointer-events-none absolute bottom-2 right-2 h-3.5 w-3.5 border-b border-r border-[rgb(var(--accent-light))]/40"></span>

        {{--
            $sistemas (lista de sistemas PÚBLICOS) só importa pra escolha
            livre -- vindo de uma campanha (?campanha_id=X), o sistema já
            está determinado pela campanha (pode até ser privado, o
            jogador já tem acesso por participar dela), então o formulário
            sempre pode renderizar nesse caso, mesmo com $sistemas vazio.
        --}}
        @if ($sistemas->isEmpty() && ! $campanha)
            <p class="text-[.9rem] italic text-parchment/40">
                Nenhum sistema público disponível ainda. Peça pro criador de um sistema marcar ele como público, ou aguarde algum ficar disponível.
            </p>
        @else
            <form method="POST" action="{{ route('jogador.personagens.store') }}" class="flex flex-col gap-6">
                @csrf
                @if ($campanha)
                    <input type="hidden" name="campanha_id" value="{{ $campanha->id }}">
                @endif

                <div>
                    <label for="nome" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Nome do Personagem
                    </label>
                    <input
                        type="text" id="nome" name="nome" maxlength="100" value="{{ old('nome') }}"
                        class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/20 focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10"
                        placeholder="Ex: Aragorn, Filho de Arathorn"
                    >
                </div>

                <div>
                    <label class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Sistema
                    </label>
                    @if ($campanha)
                        <input type="hidden" name="sistema_id" value="{{ $campanha->sistema_id }}">
                        <p class="rounded border border-white/10 bg-white/[.02] px-3.5 py-2.5 text-parchment/70">
                            {{ $campanha->sistema->nome }}
                        </p>
                        <p class="mt-2 text-[.8rem] italic text-parchment/30">
                            Já vinculado à campanha "{{ $campanha->nome }}" -- assim que criar, você já pode colocar esse personagem na mesa virtual dela.
                        </p>
                    @else
                        <select id="sistema_id" name="sistema_id"
                            class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
                            <option value="" class="bg-ink">Selecione...</option>
                            @foreach ($sistemas as $sistema)
                                <option value="{{ $sistema->id }}" class="bg-ink" {{ old('sistema_id') == $sistema->id ? 'selected' : '' }}>
                                    {{ $sistema->nome }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-2 text-[.8rem] italic text-parchment/30">
                            Depois de criar, você preenche os atributos e escolhe classe/raça/magias (o que o sistema tiver definido) na tela seguinte.
                        </p>
                    @endif
                </div>

                <div class="mt-2 flex items-center gap-3">
                    <button type="submit"
                        class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 hover:shadow-[0_0_20px_rgb(var(--accent)/0.4)]">
                        Criar e Editar
                    </button>
                    <a href="{{ route('jogador.personagens.index') }}"
                       class="rounded border border-white/15 px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-parchment/50 no-underline transition-colors hover:text-parchment">
                        Cancelar
                    </a>
                </div>
            </form>
        @endif
    </div>

</x-layouts.app>
