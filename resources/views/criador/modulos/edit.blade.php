<x-layouts.app title="{{ $modulo->nome }} — {{ $sistema->nome }}" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',       'route' => 'criador.painel'],
        ['label' => 'Sistemas',     'route' => 'criador.sistemas.index'],
        ['label' => $sistema->nome, 'route' => 'criador.sistemas.edit', 'params' => $sistema],
        ['label' => 'Módulos',      'route' => 'criador.sistemas.modulos.index', 'params' => $sistema],
        ['label' => $modulo->nome,  'route' => null],
    ]" />

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    <h1 class="mb-7 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Editar Módulo
    </h1>

    <div class="mb-6 rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm">
        <form
            method="POST" action="{{ route('criador.sistemas.modulos.update', [$sistema, $modulo]) }}"
            x-data="{ papel: {{ Js::from(old('papel', $modulo->papel)) }} }"
            class="flex flex-wrap items-end gap-4"
        >
            @csrf
            @method('PUT')

            <div class="min-w-[220px] flex-1">
                <label for="nome" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Nome do Módulo
                </label>
                <input
                    type="text" id="nome" name="nome" value="{{ old('nome', $modulo->nome) }}" maxlength="80"
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10 @error('nome') border-red-500/60 @enderror"
                >
                @error('nome')
                    <span class="mt-1 block text-[.75rem] text-red-400">{{ $message }}</span>
                @enderror
            </div>

            <div class="min-w-[220px]">
                <label for="papel" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Tipo
                </label>
                <select id="papel" name="papel" x-model="papel"
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
                    <option value="catalogo" class="bg-ink" {{ old('papel', $modulo->papel) === 'catalogo' ? 'selected' : '' }}>Catálogo</option>
                    <option value="ficha" class="bg-ink" {{ old('papel', $modulo->papel) === 'ficha' ? 'selected' : '' }}>Atributos da Ficha</option>
                </select>
            </div>

            <div class="min-w-[220px]" x-show="papel === 'catalogo'" x-cloak>
                <label for="papel_catalogo" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Papel no catálogo
                </label>
                <select id="papel_catalogo" name="papel_catalogo"
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
                    <option value="" class="bg-ink" {{ old('papel_catalogo', $modulo->papel_catalogo) === null ? 'selected' : '' }}>Genérico</option>
                    <option value="classe" class="bg-ink" {{ old('papel_catalogo', $modulo->papel_catalogo) === 'classe' ? 'selected' : '' }}>Classe (concede nível)</option>
                    <option value="raca" class="bg-ink" {{ old('papel_catalogo', $modulo->papel_catalogo) === 'raca' ? 'selected' : '' }}>Raça / Linhagem</option>
                    <option value="condicao" class="bg-ink" {{ old('papel_catalogo', $modulo->papel_catalogo) === 'condicao' ? 'selected' : '' }}>Condições (pode ser ligada num token da Mesa Virtual)</option>
                </select>
            </div>

            <label class="flex cursor-pointer items-center gap-3 pb-2.5">
                <span class="relative">
                    <input type="checkbox" name="ativo" value="1" class="peer sr-only" {{ old('ativo', $modulo->ativo) ? 'checked' : '' }}>
                    <span class="block h-6 w-11 rounded-full bg-white/10 transition-colors peer-checked:bg-emerald-600/60"></span>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-5"></span>
                </span>
                <span class="text-[.85rem] text-parchment/50">Ativo</span>
            </label>

            <label class="flex cursor-pointer items-center gap-3 pb-2.5" x-show="papel === 'catalogo'" x-cloak>
                <span class="relative">
                    <input type="checkbox" name="visivel_para_jogador" value="1" class="peer sr-only" {{ old('visivel_para_jogador', $modulo->visivel_para_jogador) ? 'checked' : '' }}>
                    <span class="block h-6 w-11 rounded-full bg-white/10 transition-colors peer-checked:bg-sky-500/60"></span>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-5"></span>
                </span>
                <span class="text-[.85rem] text-parchment/50">Visível ao jogador</span>
            </label>

            <label class="flex cursor-pointer items-center gap-3 pb-2.5" x-show="papel === 'catalogo'" x-cloak
                title="O jogador só pode ter 1 item deste catálogo por vez (ex: Raça, Antecedente) -- pra escolher outro, precisa remover o atual primeiro. Não marque em algo que aceita várias escolhas (ex: Classes, pra multiclasse; Magias; Itens).">
                <span class="relative">
                    <input type="checkbox" name="selecao_unica" value="1" class="peer sr-only" {{ old('selecao_unica', $modulo->selecao_unica) ? 'checked' : '' }}>
                    <span class="block h-6 w-11 rounded-full bg-white/10 transition-colors peer-checked:bg-lore/60"></span>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-5"></span>
                </span>
                <span class="text-[.85rem] text-parchment/50">Escolha única (só 1 item por ficha)</span>
            </label>

            <button type="submit"
                class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-5 py-2.5 font-heading text-[.68rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                Salvar
            </button>

            <button type="button"
                @click="$dispatch('confirm-delete', {
                    action: '{{ route('criador.sistemas.modulos.destroy', [$sistema, $modulo]) }}',
                    nome: '{{ addslashes($modulo->nome) }}'
                })"
                class="rounded border border-ember/40 px-5 py-2.5 font-heading text-[.68rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                Excluir
            </button>
        </form>
    </div>

    <livewire:criador.campos-manager :modulo="$modulo" />

    @if ($modulo->ehCatalogo())
        <div class="mt-6 flex items-center justify-between rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
            <div>
                <div class="font-heading text-[.9rem] text-parchment">Catálogo de Conteúdo</div>
                <div class="text-[.8rem] text-parchment/40">
                    {{ $modulo->conteudos()->count() }} {{ Str::plural('item', $modulo->conteudos()->count()) }} cadastrado{{ $modulo->conteudos()->count() != 1 ? 's' : '' }}
                </div>
            </div>
            <a href="{{ route('criador.sistemas.modulos.conteudos.index', [$sistema, $modulo]) }}"
               class="rounded border border-accent/50 px-4 py-2 font-heading text-[.68rem] uppercase tracking-wider text-accent no-underline transition-colors hover:bg-accent/10">
                Ver Catálogo →
            </a>
        </div>
    @else
        <div class="mt-6 rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
            <div class="font-heading text-[.9rem] text-parchment">Atributos da Ficha</div>
            <p class="mt-1 text-[.8rem] text-parchment/40">
                Este módulo não tem catálogo -- os campos definidos acima aparecem direto na ficha de qualquer personagem que use o sistema "{{ $sistema->nome }}".
            </p>
        </div>
    @endif

    <x-modal-confirm title="Excluir Módulo" confirm-label="Sim, excluir">
        Tem certeza que deseja excluir <strong class="text-parchment" x-text="nome"></strong>?
        Todos os campos definidos nele também serão removidos.
    </x-modal-confirm>

</x-layouts.app>
