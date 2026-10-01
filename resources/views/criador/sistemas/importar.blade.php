<x-layouts.app title="Importar Sistema — RPG D20" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',   'route' => 'criador.painel'],
        ['label' => 'Sistemas', 'route' => 'criador.sistemas.index'],
        ['label' => 'Importar', 'route' => null],
    ]" />

    <h1 class="mb-7 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Importar Sistema
    </h1>

    @if (session('erro'))
        <x-alert type="error">{{ session('erro') }}</x-alert>
    @endif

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

        <p class="mb-5 text-[.88rem] text-parchment/50">
            Escolha um arquivo <code class="text-accent/70">.json</code> exportado de outro sistema (próprio ou de outra instalação do site). Um sistema NOVO é criado com toda a estrutura e o catálogo do arquivo -- ele nasce privado, revise antes de tornar público.
        </p>

        <form method="POST" action="{{ route('criador.sistemas.importar') }}" enctype="multipart/form-data">
            @csrf

            <label for="arquivo" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                Arquivo .json
            </label>
            <input type="file" id="arquivo" name="arquivo" accept="application/json,.json" required
                class="w-full text-[.85rem] text-parchment/70 file:mr-3 file:rounded file:border file:border-accent/25 file:bg-white/[.04] file:px-3 file:py-2 file:text-[.72rem] file:uppercase file:text-parchment/70">
            @error('arquivo')
                <span class="mt-1 block text-[.75rem] text-red-400">{{ $message }}</span>
            @enderror

            <div class="mt-6 flex items-center gap-3">
                <button type="submit"
                    class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 hover:shadow-[0_0_20px_rgb(var(--accent)/0.4)]">
                    Importar
                </button>
                <a href="{{ route('criador.sistemas.index') }}"
                   class="rounded border border-white/15 px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-parchment/50 no-underline transition-colors hover:text-parchment">
                    Cancelar
                </a>
            </div>
        </form>
    </div>

</x-layouts.app>
