<x-layouts.app title="Novo Módulo — {{ $sistema->nome }}" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',       'route' => 'criador.painel'],
        ['label' => 'Sistemas',     'route' => 'criador.sistemas.index'],
        ['label' => $sistema->nome, 'route' => 'criador.sistemas.edit', 'params' => $sistema],
        ['label' => 'Módulos',      'route' => 'criador.sistemas.modulos.index', 'params' => $sistema],
        ['label' => 'Novo',         'route' => null],
    ]" />

    <h1 class="mb-7 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Novo Módulo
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

    <div class="relative max-w-xl overflow-hidden rounded border border-accent/20 bg-ink/60 p-8 backdrop-blur-sm">
        <span class="pointer-events-none absolute left-2 top-2 h-3.5 w-3.5 border-l border-t border-[rgb(var(--accent-light))]/40"></span>
        <span class="pointer-events-none absolute bottom-2 right-2 h-3.5 w-3.5 border-b border-r border-[rgb(var(--accent-light))]/40"></span>

        <form
            method="POST" action="{{ route('criador.sistemas.modulos.store', $sistema) }}"
            x-data="{
                nome: {{ Js::from(old('nome', '')) }},
                nomeTouched: {{ $errors->has('nome') ? 'true' : 'false' }},
                papel: {{ Js::from(old('papel', 'catalogo')) }},
                get erro() {
                    if (this.nome.trim().length === 0) return 'O nome do módulo é obrigatório.';
                    if (this.nome.trim().length < 2) return 'O nome deve ter pelo menos 2 caracteres.';
                    if (this.nome.length > 80) return 'O nome não pode ultrapassar 80 caracteres.';
                    return null;
                }
            }"
            @submit="nomeTouched = true; if (erro) { $event.preventDefault() }"
            class="flex flex-col gap-6"
        >
            @csrf

            <div>
                <label for="nome" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Nome do Módulo
                </label>
                <input
                    type="text" id="nome" name="nome" x-model="nome" maxlength="80"
                    @blur="nomeTouched = true"
                    :class="(nomeTouched && erro) ? 'border-red-500/60 focus:ring-red-500/10' : 'border-accent/25 focus:ring-accent/10'"
                    class="w-full rounded border bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/20 focus:outline-none focus:ring-2"
                    placeholder="Ex: classes, racas, magias, criaturas..."
                >
                <div class="mt-1 flex justify-between text-[.75rem]">
                    <span class="text-red-400" x-show="nomeTouched && erro" x-cloak x-text="erro"></span>
                    <span x-text="`${nome.length} / 80`" :class="nome.length > 70 ? 'text-ember' : 'text-parchment/25'" class="ml-auto"></span>
                </div>
            </div>

            <div>
                <label class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Tipo de Módulo
                </label>
                <div class="flex flex-col gap-2">
                    <label class="flex cursor-pointer items-start gap-3 rounded border p-3.5 transition-colors"
                        :class="papel === 'catalogo' ? 'border-accent/50 bg-accent/[.06]' : 'border-white/10 hover:border-white/20'">
                        <input type="radio" name="papel" value="catalogo" x-model="papel" class="mt-1">
                        <span>
                            <span class="block text-[.88rem] text-parchment">Catálogo</span>
                            <span class="block text-[.78rem] text-parchment/40">Uma lista de itens que o jogador escolhe -- classes, raças, magias, itens, talentos...</span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-3 rounded border p-3.5 transition-colors"
                        :class="papel === 'ficha' ? 'border-accent/50 bg-accent/[.06]' : 'border-white/10 hover:border-white/20'">
                        <input type="radio" name="papel" value="ficha" x-model="papel" class="mt-1">
                        <span>
                            <span class="block text-[.88rem] text-parchment">Atributos da Ficha</span>
                            <span class="block text-[.78rem] text-parchment/40">Os campos aqui aparecem direto na ficha de qualquer personagem desse sistema -- Força, Vida, CA...</span>
                        </span>
                    </label>
                </div>
                <p class="mt-2 text-[.8rem] italic text-parchment/30">
                    Depois de criar, você define os campos desse módulo.
                </p>
            </div>

            <div x-show="papel === 'catalogo'" x-cloak>
                <label for="papel_catalogo" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Papel dentro do catálogo (opcional)
                </label>
                <select id="papel_catalogo" name="papel_catalogo"
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
                    <option value="" class="bg-ink" {{ old('papel_catalogo') === null ? 'selected' : '' }}>Genérico (magias, itens, talentos...)</option>
                    <option value="classe" class="bg-ink" {{ old('papel_catalogo') === 'classe' ? 'selected' : '' }}>Classe (concede nível ao personagem)</option>
                    <option value="raca" class="bg-ink" {{ old('papel_catalogo') === 'raca' ? 'selected' : '' }}>Raça / Linhagem</option>
                    <option value="condicao" class="bg-ink" {{ old('papel_catalogo') === 'condicao' ? 'selected' : '' }}>Condições (pode ser ligada num token da Mesa Virtual)</option>
                </select>
                <p class="mt-2 text-[.8rem] italic text-parchment/30">
                    Marcar "Classe"/"Raça" identifica esse módulo pra ficha (nível do personagem, etc.)
                    sem depender do nome do módulo ser exatamente "classes"/"racas".
                </p>
            </div>

            <div class="flex items-center gap-3">
                <button type="submit"
                    class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 hover:shadow-[0_0_20px_rgb(var(--accent)/0.4)]">
                    Criar Módulo
                </button>
                <a href="{{ route('criador.sistemas.modulos.index', $sistema) }}"
                   class="rounded border border-white/15 px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-parchment/50 no-underline transition-colors hover:text-parchment">
                    Cancelar
                </a>
            </div>
        </form>
    </div>

</x-layouts.app>
