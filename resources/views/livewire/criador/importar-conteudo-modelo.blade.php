<div class="rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm">
    <div class="mb-1 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.2em] text-accent/50">
        Comece com um Modelo Pronto
        <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
    </div>
    <p class="mb-5 text-[.82rem] text-parchment/50">
        Escolha os TIPOS de módulo que você quer já vir com os campos
        certos (ao estilo D&D) -- ex: "Magia" já vem com Nível, Escola,
        Tempo de Conjuração etc. Nenhum item pronto é criado, só a
        estrutura: o conteúdo (suas próprias magias, raças, habilidades)
        você cria do seu jeito depois. Nenhuma pressa: pule se preferir
        montar tudo do zero.
    </p>

    @php $categorias = \App\Support\ModelosDeConteudo::categorias(); @endphp

    <div class="flex flex-col gap-2">
        @foreach ($categorias as $chave => $categoria)
            @php
                $nomesCampos = array_keys($categoria['campos']);
                $nomesExemplos = array_keys($categoria['exemplos']);
                $exemplosMostrados = array_slice($nomesExemplos, 0, 6);
            @endphp
            <label class="flex cursor-pointer items-start gap-3 rounded border border-accent/10 bg-white/[.02] px-4 py-3 hover:bg-white/[.04]">
                <input type="checkbox" value="{{ $chave }}" wire:model="selecionados"
                    class="mt-1 h-3.5 w-3.5 shrink-0 rounded-sm border-accent/40 bg-white/[.04] text-accent focus:ring-0 focus:ring-offset-0">
                <span class="flex-1">
                    <span class="block font-heading text-[.8rem] uppercase tracking-wider text-parchment/80">{{ $categoria['titulo'] }}</span>
                    <span class="mt-0.5 block text-[.75rem] text-parchment/45">
                        @if ($nomesCampos !== [])
                            Campos: {{ implode(', ', $nomesCampos) }}
                        @else
                            Sem campos extras -- usa nome e descrição do próprio item.
                        @endif
                    </span>
                    <span class="mt-0.5 block text-[.7rem] italic text-parchment/30">
                        ex: {{ implode(', ', $exemplosMostrados) }}{{ count($nomesExemplos) > count($exemplosMostrados) ? ', ...' : '' }}
                    </span>
                </span>
            </label>
        @endforeach
    </div>

    <div class="mt-6 flex items-center gap-4">
        <button type="button" wire:click="importar" wire:loading.attr="disabled" wire:target="importar"
            class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-5 py-2 font-heading text-[.7rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 disabled:opacity-50">
            Importar Selecionados
        </button>
        <a href="{{ route('criador.sistemas.modulos.index', $sistema) }}" class="text-[.78rem] text-parchment/40 underline decoration-dotted hover:text-parchment/70">
            Prefiro montar do zero
        </a>
    </div>
</div>
