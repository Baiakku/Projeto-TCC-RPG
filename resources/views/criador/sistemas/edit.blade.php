<x-layouts.app title="Editar Sistema — RPG D20" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',        'route' => 'criador.painel'],
        ['label' => 'Sistemas',      'route' => 'criador.sistemas.index'],
        ['label' => $sistema->nome,  'route' => null],
    ]" />

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif
    @if (session('erro'))
        <x-alert type="error">{{ session('erro') }}</x-alert>
    @endif

    <h1 class="mb-7 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Editar Sistema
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

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[1fr_280px]">

        {{-- coluna principal --}}
        <form
            method="POST" action="{{ route('criador.sistemas.update', $sistema) }}"
            x-data="{
                nome: {{ Js::from(old('nome', $sistema->nome)) }},
                descricao: {{ Js::from(old('descricao', $sistema->descricao ?? '')) }},
            }"
            class="relative overflow-hidden rounded border border-accent/20 bg-ink/60 p-8 backdrop-blur-sm"
        >
            <span class="pointer-events-none absolute left-2 top-2 h-3.5 w-3.5 border-l border-t border-[rgb(var(--accent-light))]/40"></span>
            <span class="pointer-events-none absolute bottom-2 right-2 h-3.5 w-3.5 border-b border-r border-[rgb(var(--accent-light))]/40"></span>

            @csrf
            @method('PUT')

            <div class="flex flex-col gap-6">
                <div>
                    <label for="nome" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Nome do Sistema
                    </label>
                    <input
                        type="text" id="nome" name="nome" x-model="nome" maxlength="100"
                        class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10 @error('nome') border-red-500/60 @enderror"
                    >
                    <div class="mt-1 flex justify-between text-[.75rem]">
                        @error('nome') <span class="text-red-400">{{ $message }}</span> @else <span></span> @enderror
                        <span x-text="`${nome.length} / 100`" :class="nome.length > 90 ? 'text-ember' : 'text-parchment/25'"></span>
                    </div>
                </div>

                <div>
                    <label for="sistema_base_id" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Baseado em <span class="normal-case tracking-normal text-parchment/25">(opcional)</span>
                    </label>
                    <select id="sistema_base_id" name="sistema_base_id"
                        class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
                        <option value="" class="bg-ink">Sistema original (do zero)</option>
                        @foreach ($sistemasBase as $s)
                            <option value="{{ $s->id }}" class="bg-ink" {{ old('sistema_base_id', $sistema->sistema_base_id) == $s->id ? 'selected' : '' }}>
                                {{ $s->nome }}
                            </option>
                        @endforeach
                    </select>
                    @error('sistema_base_id')
                        <span class="mt-1 block text-[.75rem] text-red-400">{{ $message }}</span>
                    @enderror
                </div>

                <div>
                    <label for="descricao" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Descrição <span class="normal-case tracking-normal text-parchment/25">(opcional)</span>
                    </label>
                    <textarea
                        id="descricao" name="descricao" x-model="descricao" maxlength="2000" rows="5"
                        class="w-full resize-none rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10 @error('descricao') border-red-500/60 @enderror"
                    ></textarea>
                    <div class="mt-1 flex justify-between text-[.75rem]">
                        @error('descricao') <span class="text-red-400">{{ $message }}</span> @else <span></span> @enderror
                        <span x-text="`${descricao.length} / 2000`" :class="descricao.length > 1900 ? 'text-ember' : 'text-parchment/25'"></span>
                    </div>
                </div>

                <div>
                    <label class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Visibilidade
                    </label>
                    <label class="flex w-fit cursor-pointer items-center gap-3">
                        <span class="relative">
                            <input type="checkbox" name="publico" value="1" class="peer sr-only"
                                {{ old('publico', $sistema->publico) ? 'checked' : '' }}>
                            <span class="block h-6 w-11 rounded-full bg-white/10 transition-colors peer-checked:bg-accent/60"></span>
                            <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-5 peer-checked:bg-[rgb(var(--accent-fg))]"></span>
                        </span>
                        <span class="text-[.9rem] text-parchment/60">Público — outros mestres podem usar</span>
                    </label>
                </div>

                <div class="mt-2 flex items-center gap-3">
                    <button type="submit"
                        class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 hover:shadow-[0_0_20px_rgb(var(--accent)/0.4)]">
                        Salvar Alterações
                    </button>
                    <a href="{{ route('criador.sistemas.index') }}"
                       class="rounded border border-white/15 px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-parchment/50 no-underline transition-colors hover:text-parchment">
                        Cancelar
                    </a>
                </div>
            </div>
        </form>

        {{-- coluna lateral --}}
        <div class="flex flex-col gap-5">
            <div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
                <div class="mb-3 font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Resumo</div>
                <div class="flex flex-col gap-2 text-[.85rem] text-parchment/55">
                    <div class="flex justify-between"><span>Módulos</span><span class="text-parchment">{{ $sistema->modulos()->count() }}</span></div>
                    <div class="flex justify-between"><span>Itens no catálogo</span><span class="text-parchment">{{ $sistema->conteudos()->count() }}</span></div>
                    <div class="flex justify-between"><span>Campanhas usando</span><span class="text-parchment">{{ $sistema->campanhas()->count() }}</span></div>
                </div>
                <a href="{{ route('criador.sistemas.modulos.index', $sistema) }}"
                   class="mt-4 block rounded border border-accent/40 px-4 py-2 text-center font-heading text-[.68rem] uppercase tracking-wider text-accent no-underline transition-colors hover:bg-accent/10">
                    Ver Módulos →
                </a>
                <a href="{{ route('criador.sistemas.layout-ficha', $sistema) }}"
                   class="mt-2 block rounded border border-accent/40 px-4 py-2 text-center font-heading text-[.68rem] uppercase tracking-wider text-accent no-underline transition-colors hover:bg-accent/10">
                    Layout da Ficha →
                </a>
                <a href="{{ route('criador.sistemas.colaboradores', $sistema) }}"
                   class="mt-2 block rounded border border-white/15 px-4 py-2 text-center font-heading text-[.68rem] uppercase tracking-wider text-parchment/60 no-underline transition-colors hover:text-parchment">
                    Colaboradores ({{ $sistema->colaboradores()->count() }}) →
                </a>
                <a href="{{ route('criador.sistemas.exportar', $sistema) }}"
                   class="mt-2 block rounded border border-white/15 px-4 py-2 text-center font-heading text-[.68rem] uppercase tracking-wider text-parchment/60 no-underline transition-colors hover:text-parchment">
                    Exportar JSON ↓
                </a>
            </div>

            <div class="rounded border border-ember/25 bg-ember/[.04] p-5">
                <div class="mb-1 font-heading text-[.7rem] uppercase tracking-wider text-ember/80">Zona de Perigo</div>
                <p class="mb-3 text-[.8rem] text-parchment/40">
                    Excluir aqui apaga os módulos, campos e itens de catálogo junto. Só é bloqueado se já houver campanha ou ficha de personagem usando este sistema.
                </p>
                <button
                    type="button"
                    @click="$dispatch('confirm-delete', {
                        action: '{{ route('criador.sistemas.destroy', $sistema) }}',
                        nome: '{{ addslashes($sistema->nome) }}',
                        modulos: {{ $sistema->modulos()->count() }},
                        itens: {{ $sistema->conteudos()->count() }}
                    })"
                    class="w-full rounded border border-ember/40 px-4 py-2 font-heading text-[.7rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10"
                >
                    Excluir Sistema
                </button>
            </div>
        </div>
    </div>

    <x-modal-confirm title="Excluir Sistema" confirm-label="Sim, excluir">
        Tem certeza que deseja excluir <strong class="text-parchment" x-text="nome"></strong>?
        Essa ação não pode ser desfeita.
    </x-modal-confirm>

</x-layouts.app>
