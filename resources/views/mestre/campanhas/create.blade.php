<x-layouts.app title="Nova Campanha — RPG D20" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',    'route' => 'mestre.painel'],
        ['label' => 'Campanhas', 'route' => 'mestre.campanhas.index'],
        ['label' => 'Nova',      'route' => null],
    ]" />

    <h1 class="mb-7 bg-gradient-to-br from-gold-light to-gold bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Nova Campanha
    </h1>

    {{--
        Fica como rede de segurança: só aparece se o formulário for enviado sem passar
        pela validação do Alpine (ex: JavaScript desabilitado no navegador) e o servidor
        pegar algum erro que o cliente não checou. Em uso normal, o Alpine já barra o
        envio antes disso.
    --}}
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
        <span class="pointer-events-none absolute left-2 top-2 h-3.5 w-3.5 border-l border-t border-gold/40"></span>
        <span class="pointer-events-none absolute bottom-2 right-2 h-3.5 w-3.5 border-b border-r border-gold/40"></span>

        {{--
            "Touched" começa true se o servidor já rejeitou esse campo numa tentativa
            anterior (assim o erro aparece na hora, sem esperar o usuário sair do campo).
            Fora isso, cada campo só mostra erro depois que o usuário interage com ele
            (@blur) -- pra não gritar "obrigatório!" antes mesmo da pessoa digitar algo.

            erros/válido: espelham as MESMAS regras do CampanhaController::store() --
            nome obrigatório (3 a 150 caracteres), sistema obrigatório, descrição até
            2000. Se um dia a regra do servidor mudar, lembre de atualizar aqui também.
        --}}
        <form
            method="POST" action="{{ route('mestre.campanhas.store') }}"
            x-data="{
                nome: {{ Js::from(old('nome', '')) }},
                descricao: {{ Js::from(old('descricao', '')) }},
                sistemaId: {{ Js::from((string) old('sistema_id', '')) }},
                sistemas: {{ Js::from($sistemas) }},

                nomeTouched: {{ $errors->has('nome') ? 'true' : 'false' }},
                sistemaTouched: {{ $errors->has('sistema_id') ? 'true' : 'false' }},
                descricaoTouched: {{ $errors->has('descricao') ? 'true' : 'false' }},

                get sistemaSelecionado() {
                    return this.sistemas.find(s => String(s.id) === String(this.sistemaId))
                },
                get erros() {
                    return {
                        nome: this.nome.trim().length === 0
                            ? 'O nome da campanha é obrigatório.'
                            : (this.nome.trim().length < 3
                                ? 'O nome deve ter pelo menos 3 caracteres.'
                                : (this.nome.length > 150 ? 'O nome não pode ultrapassar 150 caracteres.' : null)),
                        sistema_id: this.sistemaId === ''
                            ? 'Escolha um sistema para a campanha.'
                            : null,
                        descricao: this.descricao.length > 2000
                            ? 'A descrição não pode ultrapassar 2000 caracteres.'
                            : null,
                    }
                },
                get valido() {
                    return !this.erros.nome && !this.erros.sistema_id && !this.erros.descricao
                }
            }"
            @submit="
                nomeTouched = true; sistemaTouched = true; descricaoTouched = true;
                if (!valido) { $event.preventDefault() }
            "
            class="flex flex-col gap-6"
        >
            @csrf

            {{-- nome --}}
            <div>
                <label for="nome" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Nome da Campanha
                </label>
                <input
                    type="text" id="nome" name="nome" x-model="nome" maxlength="150"
                    @blur="nomeTouched = true"
                    :class="(nomeTouched && erros.nome) ? 'border-red-500/60 focus:ring-red-500/10' : 'border-accent/25 focus:ring-accent/10'"
                    class="w-full rounded border bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/20 focus:outline-none focus:ring-2"
                    placeholder="Ex: A Maldição de Strahd"
                >
                <div class="mt-1 flex justify-between text-[.75rem]">
                    <span class="text-red-400" x-show="nomeTouched && erros.nome" x-cloak x-text="erros.nome"></span>
                    <span x-text="`${nome.length} / 150`"
                          :class="nome.length > 140 ? 'text-ember' : 'text-parchment/25'" class="ml-auto"></span>
                </div>
            </div>

            {{-- sistema --}}
            <div>
                <label for="sistema_id" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Sistema de RPG
                </label>
                <select
                    id="sistema_id" name="sistema_id" x-model="sistemaId"
                    @blur="sistemaTouched = true" @change="sistemaTouched = true"
                    :class="(sistemaTouched && erros.sistema_id) ? 'border-red-500/60 focus:ring-red-500/10' : 'border-accent/25 focus:ring-accent/10'"
                    class="w-full rounded border bg-white/[.04] px-3.5 py-2.5 text-parchment focus:outline-none focus:ring-2"
                >
                    <option value="" class="bg-ink">Selecione um sistema...</option>
                    <template x-for="sistema in sistemas" :key="sistema.id">
                        <option :value="sistema.id" x-text="sistema.nome" class="bg-ink"></option>
                    </template>
                </select>
                <span class="mt-1 block text-[.75rem] text-red-400" x-show="sistemaTouched && erros.sistema_id" x-cloak x-text="erros.sistema_id"></span>

                <div
                    x-show="sistemaSelecionado"
                    x-cloak
                    x-transition
                    class="mt-3 rounded border border-accent/15 bg-accent/[.05] p-3.5"
                >
                    <div class="font-heading text-[.85rem] text-gold-light" x-text="sistemaSelecionado?.nome"></div>
                    <p class="mt-1 text-[.85rem] text-parchment/45" x-text="sistemaSelecionado?.descricao || 'Sem descrição.'"></p>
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
                    placeholder="Do que se trata essa aventura?"
                ></textarea>
                <div class="mt-1 flex justify-between text-[.75rem]">
                    <span class="text-red-400" x-show="descricaoTouched && erros.descricao" x-cloak x-text="erros.descricao"></span>
                    <span x-text="`${descricao.length} / 2000`"
                          :class="descricao.length > 1900 ? 'text-ember' : 'text-parchment/25'" class="ml-auto"></span>
                </div>
            </div>

            {{-- ações --}}
            <div class="mt-2 flex items-center gap-3">
                <button type="submit"
                    class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 hover:shadow-[0_0_20px_rgb(var(--accent)/0.4)]">
                    Criar Campanha
                </button>
                <a href="{{ route('mestre.campanhas.index') }}"
                   class="rounded border border-white/15 px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-parchment/50 no-underline transition-colors hover:text-parchment">
                    Cancelar
                </a>
            </div>
        </form>
    </div>

</x-layouts.app>