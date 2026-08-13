<x-layouts.app title="Novo Sistema — RPG D20" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',   'route' => 'criador.painel'],
        ['label' => 'Sistemas', 'route' => 'criador.sistemas.index'],
        ['label' => 'Novo',     'route' => null],
    ]" />

    <h1 class="mb-7 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Novo Sistema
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

        <form
            method="POST" action="{{ route('criador.sistemas.store') }}"
            x-data="{
                nome: {{ Js::from(old('nome', '')) }},
                descricao: {{ Js::from(old('descricao', '')) }},
                sistemaBaseId: {{ Js::from((string) old('sistema_base_id', $baseSelecionada ?? '')) }},
                publico: {{ old('publico') ? 'true' : 'false' }},
                sistemasBase: {{ Js::from($sistemasBase) }},

                nomeTouched: {{ $errors->has('nome') ? 'true' : 'false' }},
                descricaoTouched: {{ $errors->has('descricao') ? 'true' : 'false' }},

                get sistemaBaseSelecionado() {
                    return this.sistemasBase.find(s => String(s.id) === String(this.sistemaBaseId))
                },
                get erros() {
                    return {
                        nome: this.nome.trim().length === 0
                            ? 'O nome do sistema é obrigatório.'
                            : (this.nome.trim().length < 3
                                ? 'O nome deve ter pelo menos 3 caracteres.'
                                : (this.nome.length > 100 ? 'O nome não pode ultrapassar 100 caracteres.' : null)),
                        descricao: this.descricao.length > 2000
                            ? 'A descrição não pode ultrapassar 2000 caracteres.'
                            : null,
                    }
                },
                get valido() {
                    return !this.erros.nome && !this.erros.descricao
                }
            }"
            @submit="
                nomeTouched = true; descricaoTouched = true;
                if (!valido) { $event.preventDefault() }
            "
            class="flex flex-col gap-6"
        >
            @csrf

            {{-- nome --}}
            <div>
                <label for="nome" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Nome do Sistema
                </label>
                <input
                    type="text" id="nome" name="nome" x-model="nome" maxlength="100"
                    @blur="nomeTouched = true"
                    :class="(nomeTouched && erros.nome) ? 'border-red-500/60 focus:ring-red-500/10' : 'border-accent/25 focus:ring-accent/10'"
                    class="w-full rounded border bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/20 focus:outline-none focus:ring-2"
                    placeholder="Ex: Forja Arcana D20"
                >
                <div class="mt-1 flex justify-between text-[.75rem]">
                    <span class="text-red-400" x-show="nomeTouched && erros.nome" x-cloak x-text="erros.nome"></span>
                    <span x-text="`${nome.length} / 100`"
                          :class="nome.length > 90 ? 'text-ember' : 'text-parchment/25'" class="ml-auto"></span>
                </div>
            </div>

            {{-- baseado em (opcional) --}}
            <div>
                <label for="sistema_base_id" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Baseado em <span class="normal-case tracking-normal text-parchment/25">(opcional)</span>
                </label>
                <select
                    id="sistema_base_id" name="sistema_base_id" x-model="sistemaBaseId"
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10"
                >
                    <option value="" class="bg-ink">Sistema original (do zero)</option>
                    <template x-for="s in sistemasBase" :key="s.id">
                        <option :value="s.id" x-text="s.nome" class="bg-ink"></option>
                    </template>
                </select>
                <div x-show="sistemaBaseSelecionado" x-cloak x-transition
                     class="mt-3 rounded border border-accent/15 bg-accent/[.05] p-3.5 text-[.85rem] text-parchment/50">
                    Seu sistema vai herdar a estrutura de <strong class="text-[rgb(var(--accent-light))]" x-text="sistemaBaseSelecionado?.nome"></strong> como ponto de partida.
                </div>
            </div>

            {{-- descrição --}}
            <div>
                <label for="descricao" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Descrição <span class="normal-case tracking-normal text-parchment/25">(opcional)</span>
                </label>
                <textarea
                    id="descricao" name="descricao" x-model="descricao" maxlength="2000" rows="4"
                    @blur="descricaoTouched = true"
                    :class="(descricaoTouched && erros.descricao) ? 'border-red-500/60 focus:ring-red-500/10' : 'border-accent/25 focus:ring-accent/10'"
                    class="w-full resize-none rounded border bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/20 focus:outline-none focus:ring-2"
                    placeholder="Do que se trata esse sistema de regras?"
                ></textarea>
                <div class="mt-1 flex justify-between text-[.75rem]">
                    <span class="text-red-400" x-show="descricaoTouched && erros.descricao" x-cloak x-text="erros.descricao"></span>
                    <span x-text="`${descricao.length} / 2000`"
                          :class="descricao.length > 1900 ? 'text-ember' : 'text-parchment/25'" class="ml-auto"></span>
                </div>
            </div>

            {{-- público/privado --}}
            <div>
                <label class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Visibilidade
                </label>
                {{--
                    "toggle switch" feito só com Tailwind: um <input type=checkbox> escondido
                    (sr-only) + duas <span> desenhando a trilha e a bolinha, reagindo ao
                    :checked do próprio input via peer-checked -- sem precisar de Alpine
                    pra isso especificamente.
                --}}
                <label class="flex w-fit cursor-pointer items-center gap-3">
                    <span class="relative">
                        <input type="checkbox" name="publico" x-model="publico" class="peer sr-only">
                        <span class="block h-6 w-11 rounded-full bg-white/10 transition-colors peer-checked:bg-accent/60"></span>
                        <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-5 peer-checked:bg-[rgb(var(--accent-fg))]"></span>
                    </span>
                    <span class="text-[.9rem] text-parchment/60" x-text="publico ? 'Público — outros mestres podem usar' : 'Privado — só você usa'"></span>
                </label>
            </div>

            {{-- ações --}}
            <div class="mt-2 flex items-center gap-3">
                <button type="submit"
                    class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 hover:shadow-[0_0_20px_rgb(var(--accent)/0.4)]">
                    Criar Sistema
                </button>
                <a href="{{ route('criador.sistemas.index') }}"
                   class="rounded border border-white/15 px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-parchment/50 no-underline transition-colors hover:text-parchment">
                    Cancelar
                </a>
            </div>
        </form>
    </div>

</x-layouts.app>
