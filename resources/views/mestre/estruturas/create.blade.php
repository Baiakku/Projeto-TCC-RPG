<x-layouts.app title="Nova Estrutura — RPG D20" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',      'route' => 'mestre.painel'],
        ['label' => 'Estruturas',  'route' => 'mestre.estruturas.index'],
        ['label' => 'Nova',        'route' => null],
    ]" />

    <h1 class="mb-7 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Nova Estrutura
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

        <form method="POST" action="{{ route('mestre.estruturas.store') }}"
            x-data="{ publico: {{ old('publico') ? 'true' : 'false' }} }"
            class="flex flex-col gap-6"
        >
            @csrf

            <div>
                <label for="nome" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Nome da Estrutura
                </label>
                <input
                    type="text" id="nome" name="nome" maxlength="100" value="{{ old('nome') }}"
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/20 focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10"
                    placeholder="Ex: Casinha com Porta"
                >
            </div>

            <div>
                <label for="descricao" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Descrição <span class="normal-case tracking-normal text-parchment/25">(opcional)</span>
                </label>
                <textarea
                    id="descricao" name="descricao" maxlength="1000" rows="4"
                    class="w-full resize-none rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/20 focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10"
                    placeholder="Do que se trata esse pedaço de mapa?"
                >{{ old('descricao') }}</textarea>
            </div>

            <div>
                <label class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Visibilidade
                </label>
                <label class="flex w-fit cursor-pointer items-center gap-3">
                    <span class="relative">
                        <input type="checkbox" name="publico" x-model="publico" class="peer sr-only">
                        <span class="block h-6 w-11 rounded-full bg-white/10 transition-colors peer-checked:bg-accent/60"></span>
                        <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-5 peer-checked:bg-[rgb(var(--accent-fg))]"></span>
                    </span>
                    <span class="text-[.9rem] text-parchment/60" x-text="publico ? 'Comunidade — outros mestres podem carimbar' : 'Privado — só você usa'"></span>
                </label>
            </div>

            <p class="text-[.78rem] italic text-parchment/30">
                Depois de criar, você desenha as paredes/portas/janelas na tela seguinte, num tabuleiro em branco -- igual desenhar parede na mesa de uma sessão, só que sem token, névoa nem fundo.
            </p>

            <div class="mt-2 flex items-center gap-3">
                <button type="submit"
                    class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 hover:shadow-[0_0_20px_rgb(var(--accent)/0.4)]">
                    Criar e Editar
                </button>
                <a href="{{ route('mestre.estruturas.index') }}"
                   class="rounded border border-white/15 px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-parchment/50 no-underline transition-colors hover:text-parchment">
                    Cancelar
                </a>
            </div>
        </form>
    </div>

</x-layouts.app>
