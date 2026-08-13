<x-layouts.app title="Editar {{ $conteudo->nome }}" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',        'route' => 'criador.painel'],
        ['label' => 'Sistemas',      'route' => 'criador.sistemas.index'],
        ['label' => $sistema->nome,  'route' => 'criador.sistemas.edit', 'params' => $sistema],
        ['label' => 'Módulos',       'route' => 'criador.sistemas.modulos.index', 'params' => $sistema],
        ['label' => $modulo->nome,   'route' => 'criador.sistemas.modulos.conteudos.index', 'params' => [$sistema, $modulo]],
        ['label' => $conteudo->nome, 'route' => 'criador.sistemas.modulos.conteudos.show', 'params' => [$sistema, $modulo, $conteudo]],
        ['label' => 'Editar',        'route' => null],
    ]" />

    <h1 class="mb-7 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Editar Item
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

    <form method="POST" action="{{ route('criador.sistemas.modulos.conteudos.update', [$sistema, $modulo, $conteudo]) }}"
          class="flex flex-col gap-6">
        @csrf
        @method('PUT')

        <div class="relative overflow-hidden rounded border border-accent/20 bg-ink/60 p-8 backdrop-blur-sm">
            <span class="pointer-events-none absolute left-2 top-2 h-3.5 w-3.5 border-l border-t border-[rgb(var(--accent-light))]/40"></span>
            <span class="pointer-events-none absolute bottom-2 right-2 h-3.5 w-3.5 border-b border-r border-[rgb(var(--accent-light))]/40"></span>

            <div class="flex flex-col gap-6">
                <div>
                    <label for="nome" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Nome
                    </label>
                    <input type="text" id="nome" name="nome" value="{{ old('nome', $conteudo->nome) }}" maxlength="150"
                        class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10 @error('nome') border-red-500/60 @enderror">
                    @error('nome')
                        <span class="mt-1 block text-[.75rem] text-red-400">{{ $message }}</span>
                    @enderror
                </div>

                <div>
                    <label for="descricao" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Descrição <span class="normal-case tracking-normal text-parchment/25">(opcional)</span>
                    </label>
                    <textarea id="descricao" name="descricao" rows="3" maxlength="2000"
                        class="w-full resize-none rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10 @error('descricao') border-red-500/60 @enderror">{{ old('descricao', $conteudo->descricao) }}</textarea>
                    @error('descricao')
                        <span class="mt-1 block text-[.75rem] text-red-400">{{ $message }}</span>
                    @enderror
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="visibilidade" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                            Visibilidade
                        </label>
                        <select id="visibilidade" name="visibilidade"
                            class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
                            <option value="privado" class="bg-ink" {{ old('visibilidade', $conteudo->visibilidade) === 'privado' ? 'selected' : '' }}>Privado — só você usa</option>
                            <option value="campanha" class="bg-ink" {{ old('visibilidade', $conteudo->visibilidade) === 'campanha' ? 'selected' : '' }}>Campanha — jogadores da sua mesa</option>
                            <option value="publico" class="bg-ink" {{ old('visibilidade', $conteudo->visibilidade) === 'publico' ? 'selected' : '' }}>Público — qualquer criador pode usar</option>
                        </select>
                    </div>

                    @if ($prerequisitosDisponiveis->isNotEmpty())
                        <div>
                            <label for="prerequisito_id" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                                Pré-requisito <span class="normal-case tracking-normal text-parchment/25">(opcional)</span>
                            </label>
                            <select id="prerequisito_id" name="prerequisito_id"
                                class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10 @error('prerequisito_id') border-red-500/60 @enderror">
                                <option value="" class="bg-ink">Nenhum</option>
                                @foreach ($prerequisitosDisponiveis as $p)
                                    <option value="{{ $p->id }}" class="bg-ink" {{ old('prerequisito_id', $conteudo->prerequisito_id) == $p->id ? 'selected' : '' }}>{{ $p->nome }}</option>
                                @endforeach
                            </select>
                            @error('prerequisito_id')
                                <span class="mt-1 block text-[.75rem] text-red-400">{{ $message }}</span>
                            @enderror
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @if ($campos->isNotEmpty())
            <div class="rounded border border-accent/20 bg-ink/60 p-8 backdrop-blur-sm">
                <div class="mb-5 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.2em] text-accent/50">
                    Campos de {{ $modulo->nome }}
                    <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
                </div>
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    @foreach ($campos as $campo)
                        @include('criador.conteudos.campo-input', ['campo' => $campo, 'valorAtual' => $conteudo->data_json[$campo->id] ?? null])
                    @endforeach
                </div>
            </div>
        @endif

        <div class="flex items-center gap-3">
            <button type="submit"
                class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 hover:shadow-[0_0_20px_rgb(var(--accent)/0.4)]">
                Salvar Alterações
            </button>
            <a href="{{ route('criador.sistemas.modulos.conteudos.show', [$sistema, $modulo, $conteudo]) }}"
               class="rounded border border-white/15 px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-parchment/50 no-underline transition-colors hover:text-parchment">
                Cancelar
            </a>
            <button type="button"
                x-data="{}"
                @click="$dispatch('confirm-delete', {
                    action: '{{ route('criador.sistemas.modulos.conteudos.destroy', [$sistema, $modulo, $conteudo]) }}',
                    nome: '{{ addslashes($conteudo->nome) }}'
                })"
                class="ml-auto rounded border border-ember/40 px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-ember transition-colors hover:bg-ember/10">
                Excluir
            </button>
        </div>
    </form>

    <x-modal-confirm title="Excluir Item" confirm-label="Sim, excluir">
        Tem certeza que deseja excluir <strong class="text-parchment" x-text="nome"></strong>?
    </x-modal-confirm>

</x-layouts.app>
