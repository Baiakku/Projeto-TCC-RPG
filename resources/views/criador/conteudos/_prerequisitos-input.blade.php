@php
    $dadosIniciais = $prerequisitosIniciais->map(fn ($p) => [
        'tipo'                     => $p->tipo,
        'texto'                    => $p->texto,
        'prerequisito_conteudo_id' => $p->prerequisito_conteudo_id,
        'atributo'                 => $p->atributo,
        'valor_minimo'             => $p->valor_minimo,
    ])->values();
@endphp

<div
    x-data="{
        linhas: @js($dadosIniciais),
        add(tipo) {
            this.linhas.push({ tipo: tipo, texto: '', prerequisito_conteudo_id: '', atributo: '', valor_minimo: '' });
        },
        remove(i) {
            this.linhas.splice(i, 1);
        },
    }"
    class="flex flex-col gap-3"
>
    <label class="block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
        Pré-requisitos <span class="normal-case tracking-normal text-parchment/25">(opcional -- pode adicionar quantos quiser, de tipos diferentes)</span>
    </label>

    <template x-for="(linha, index) in linhas" :key="index">
        <div class="flex flex-wrap items-center gap-2 rounded border border-white/10 bg-white/[.02] p-3">
            <select :name="`prerequisitos[${index}][tipo]`" x-model="linha.tipo"
                class="rounded border border-accent/25 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                <option value="texto" class="bg-ink">Texto livre</option>
                @if ($prerequisitosDisponiveis->isNotEmpty())
                    <option value="item" class="bg-ink">Item do catálogo</option>
                @endif
                <option value="atributo" class="bg-ink">Atributo + valor mínimo</option>
            </select>

            <template x-if="linha.tipo === 'texto'">
                <input type="text" :name="`prerequisitos[${index}][texto]`" x-model="linha.texto"
                    placeholder="Ex: Ser seguidor de uma divindade"
                    class="min-w-[220px] flex-1 rounded border border-accent/25 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
            </template>

            <template x-if="linha.tipo === 'item'">
                <select :name="`prerequisitos[${index}][prerequisito_conteudo_id]`" x-model="linha.prerequisito_conteudo_id"
                    class="min-w-[220px] flex-1 rounded border border-accent/25 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                    <option value="" class="bg-ink">Selecione um item...</option>
                    @foreach ($prerequisitosDisponiveis as $nomeModulo => $itens)
                        <optgroup label="{{ $nomeModulo }}" class="bg-ink">
                            @foreach ($itens as $p)
                                <option value="{{ $p->id }}" class="bg-ink">{{ $p->nome }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </template>

            <template x-if="linha.tipo === 'atributo'">
                <div class="flex flex-1 gap-2">
                    <input type="text" :name="`prerequisitos[${index}][atributo]`" x-model="linha.atributo"
                        placeholder="Atributo (ex: Força)"
                        class="min-w-[140px] flex-1 rounded border border-accent/25 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                    <input type="number" :name="`prerequisitos[${index}][valor_minimo]`" x-model="linha.valor_minimo"
                        placeholder="Valor mínimo"
                        class="w-32 rounded border border-accent/25 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                </div>
            </template>

            <button type="button" @click="remove(index)"
                class="flex-shrink-0 text-parchment/30 transition-colors hover:text-ember" title="Remover">
                <svg class="h-4 w-4" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 2l8 8M10 2l-8 8"/></svg>
            </button>
        </div>
    </template>

    <div class="flex flex-wrap gap-2">
        <button type="button" @click="add('texto')"
            class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
            + Texto livre
        </button>
        @if ($prerequisitosDisponiveis->isNotEmpty())
            <button type="button" @click="add('item')"
                class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                + Item do catálogo
            </button>
        @endif
        <button type="button" @click="add('atributo')"
            class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
            + Atributo + valor mínimo
        </button>
    </div>
</div>
