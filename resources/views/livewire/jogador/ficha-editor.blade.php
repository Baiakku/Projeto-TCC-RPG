<div>
    {{-- relative z-30 aqui (não só no popover em si) -- backdrop-blur-sm
         cria um stacking context próprio nesta div E em cada card do grid
         de módulos logo abaixo (eles também usam backdrop-blur-sm). Sem um
         z-index no CABEÇALHO, o z-20 do popover de foto só vale DENTRO
         desse stacking context -- não ajuda a vencer um IRMÃO (o grid de
         módulos, que pinta por cima por vir depois no DOM). Bug relatado
         pelo usuário: abrir o popover de trocar foto escondia ele atrás do
         primeiro módulo da ficha. --}}
    <div class="relative z-30 mb-4 flex flex-wrap items-center justify-between gap-3 rounded border border-accent/20 bg-ink/60 p-4 backdrop-blur-sm">
        <div class="flex items-center gap-3">
            <a href="{{ route('jogador.personagens.index') }}" class="text-parchment/40 no-underline hover:text-parchment" title="Voltar pra Meus Personagens">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M10 3L5 8l5 5"/></svg>
            </a>

            <div x-data="{ editandoFoto: false }" class="relative flex-shrink-0">
                <button type="button" @click="editandoFoto = ! editandoFoto" title="Trocar foto do personagem"
                    class="flex h-10 w-10 items-center justify-center overflow-hidden rounded-full border border-accent/30 bg-accent/10 text-[.7rem] font-heading text-accent/70 hover:border-accent/60"
                    @if ($ficha->imagem) style="background-image: url('{{ \Illuminate\Support\Facades\Storage::url($ficha->imagem) }}'); background-size: cover; background-position: center;" @endif
                >
                    @unless ($ficha->imagem)
                        {{ mb_strtoupper(mb_substr($ficha->nome, 0, 2)) }}
                    @endunless
                </button>

                <div x-show="editandoFoto" x-cloak @click.outside="editandoFoto = false" x-transition
                    class="absolute left-0 top-12 z-20 w-64 rounded border border-accent/30 bg-[#14141c] p-3 shadow-2xl">
                    <label class="mb-1.5 block font-heading text-[.62rem] uppercase tracking-wider text-parchment/50">Foto do personagem</label>
                    <input type="file" wire:model="novaImagemFicha" accept="image/*"
                        class="mb-2 max-w-full text-[.75rem] text-parchment/70 file:mr-2 file:rounded file:border file:border-accent/25 file:bg-white/[.04] file:px-2 file:py-1 file:text-[.68rem] file:uppercase file:text-parchment/70">
                    <div class="flex items-center gap-2">
                        <button type="button" wire:click="enviarImagemFicha"
                            wire:loading.attr="disabled" wire:target="novaImagemFicha,enviarImagemFicha"
                            class="rounded border border-accent/50 bg-accent/15 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-accent hover:bg-accent/25 disabled:opacity-50">
                            Enviar
                        </button>
                        @if ($ficha->imagem)
                            <button type="button" wire:click="removerImagemFicha" wire:confirm="Remover a foto desse personagem?"
                                class="rounded border border-ember/40 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-ember hover:bg-ember/10">
                                Remover
                            </button>
                        @endif
                    </div>
                    @error('novaImagemFicha') <p class="mt-1.5 text-[.72rem] text-ember">{{ $message }}</p> @enderror
                </div>
            </div>

            @if ($editandoNome)
                <input type="text" wire:model="nome" wire:keydown.enter="salvarNome" maxlength="100"
                    class="rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.9rem] text-parchment focus:border-accent/50 focus:outline-none">
                <button type="button" wire:click="salvarNome"
                    class="rounded border border-accent/50 bg-accent/15 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-accent hover:bg-accent/25">
                    Salvar
                </button>
                <button type="button" wire:click="$set('editandoNome', false)"
                    class="rounded border border-white/15 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-parchment/50 hover:text-parchment">
                    Cancelar
                </button>
                @error('nome') <span class="text-[.75rem] text-ember">{{ $message }}</span> @enderror
            @else
                <h1 class="font-heading text-xl text-parchment">{{ $ficha->nome }}</h1>
                <button type="button" wire:click="iniciarEdicaoNome" title="Renomear"
                    class="text-parchment/30 hover:text-parchment/70">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5">
                        <path d="M8.5 2l2.5 2.5-7 7H1.5v-2.5l7-7z"/>
                    </svg>
                </button>
            @endif
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('jogador.personagens.pdf', $ficha) }}"
               class="rounded border border-white/15 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-parchment/50 no-underline transition-colors hover:text-parchment">
                PDF ↓
            </a>
            <span class="rounded-full border border-accent/20 bg-accent/10 px-3 py-1 font-heading text-[.62rem] uppercase tracking-wider text-accent/80">
                {{ $ficha->sistema->nome }}
            </span>
        </div>
    </div>

    @if ($modulosFicha->isEmpty() && $modulosCatalogo->isEmpty())
        <p class="rounded border border-dashed border-parchment/10 p-8 text-center italic text-parchment/30">
            O sistema "{{ $ficha->sistema->nome }}" ainda não tem nenhum módulo definido.
        </p>
    @endif

    {{-- ── módulos ficha E catálogo, lado a lado no mesmo grid livre --
         posição/tamanho de cada MÓDULO vêm do editor visual do Criador
         (layout_x/layout_y/layout_largura/layout_altura -- ver
         LayoutFichaEditor::salvarLayoutModulos() e
         layout-ficha-editor.blade.php) -- pedido do usuário (2026-09-28)
         pra poder colocar, ex, "Perícias" do lado de "Atributos", depois
         estendido pra valer também pros módulos catálogo. "Salvar
         Atributos" sai de dentro do grid (não faz mais sentido "no fim da
         seção de atributos" quando módulos ficha podem estar espalhados
         em qualquer canto, intercalados com catálogo) -- vira uma barra
         fixa logo acima do grid, sempre visível, já que é uma ação
         global (salva TODOS os campos de TODOS os módulos ficha de uma
         vez, independente de onde cada um está desenhado). --}}
    @if ($modulosFicha->isNotEmpty() || $modulosCatalogo->isNotEmpty())
        <div x-data="{ salvo: false }" x-on:atributos-salvos.window="salvo = true; setTimeout(() => salvo = false, 2000)">
            @if ($modulosFicha->isNotEmpty())
                <div class="mb-4 flex items-center gap-3 rounded border border-accent/20 bg-ink/60 p-4 backdrop-blur-sm">
                    <button type="button" wire:click="salvarAtributos"
                        class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-5 py-2 font-heading text-[.68rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                        Salvar Atributos
                    </button>
                    <span x-show="salvo" x-cloak x-transition class="text-[.8rem] text-emerald-300">Salvo!</span>
                </div>
            @endif

            {{-- mesmo raciocínio de grid-column/grid-row inline (valores
                 genuinamente dinâmicos, não dá pra virar classe Tailwind)
                 e mesma classe .ficha-grid-livre (empilha numa coluna só
                 abaixo de 640px) já usados pro grid de CAMPOS dentro de
                 um módulo ficha, um nível abaixo. `minmax(70px,auto)`
                 aqui (diferente do grid de CAMPO logo abaixo, que fica
                 fixo em 70px) -- bug real relatado pelo usuário: expandir
                 o "ver tudo" de um item de catálogo escolhido (abaixo)
                 cresce o conteúdo da caixa, mas a linha do grid ficava
                 travada em 70px, e sem nenhum `overflow` a caixa vazava
                 visualmente por cima do que vinha depois, quebrando o
                 layout da página inteira. Com a linha "auto" o grid
                 recalcula a altura de verdade e empurra o que vem depois
                 pra baixo, sem sobrepor nada -- só os módulos de CATÁLOGO
                 têm conteúdo que expande assim (o grid de campo não tem
                 esse tipo de interação, por isso continua fixo). --}}
            <div class="ficha-grid-livre grid grid-cols-12 [grid-auto-rows:minmax(70px,auto)] gap-4">
                @foreach ($modulosFicha as $modulo)
                    <div class="rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm"
                        style="grid-column: {{ $modulo->layout_x + 1 }} / span {{ $modulo->layout_largura }}; grid-row: {{ $modulo->layout_y + 1 }} / span {{ $modulo->layout_altura }};">
                        <h2 class="mb-3 font-heading text-[.75rem] uppercase tracking-[.15em] text-accent/60">{{ $modulo->nome }}</h2>

                        @if ($modulo->campos->isEmpty())
                            <p class="text-[.8rem] italic text-parchment/25">Nenhum campo definido nesse módulo ainda.</p>
                        @else
                            <div class="ficha-grid-livre grid grid-cols-12 auto-rows-[70px] gap-4">
                                @foreach ($modulo->campos as $campo)
                                    <div style="grid-column: {{ $campo->posicao_x + 1 }} / span {{ $campo->largura }}; grid-row: {{ $campo->posicao_y + 1 }} / span {{ $campo->altura }};">
                                        @include('livewire.jogador._campo-input-ficha', ['campo' => $campo])
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach

                {{-- ── conteúdos escolhidos (módulos papel=catalogo) ── --}}
                @foreach ($modulosCatalogo as $modulo)
                    @php $escolhidos = $fichaConteudosPorModulo[$modulo->id] ?? collect(); @endphp
                    <div class="rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm" wire:key="modulo-catalogo-{{ $modulo->id }}"
                        style="grid-column: {{ $modulo->layout_x + 1 }} / span {{ $modulo->layout_largura }}; grid-row: {{ $modulo->layout_y + 1 }} / span {{ $modulo->layout_altura }};">
                        <h2 class="mb-3 font-heading text-[.75rem] uppercase tracking-[.15em] text-accent/60">{{ $modulo->nome }}</h2>

                        @if ($escolhidos->isNotEmpty())
                        <div class="mb-3 flex flex-col gap-1.5">
                            @foreach ($escolhidos as $conteudo)
                                <div wire:key="escolhido-{{ $conteudo->id }}" x-data="{ expandido: false }" class="rounded border border-white/10 bg-white/[.03] px-3 py-1.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button" @click="expandido = !expandido" title="Ver todas as informações"
                                            class="flex h-5 w-5 flex-shrink-0 items-center justify-center text-parchment/35 transition-transform hover:text-parchment"
                                            :class="{ 'rotate-90': expandido }">
                                            <svg viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 1l4 4-4 4"/></svg>
                                        </button>
                                        <span class="flex-1 truncate text-[.85rem] text-parchment/85">{{ $conteudo->nome }}</span>
                                        @if ($modulo->usaNivelDoItemEscolhido())
                                            <input type="number" min="1" value="{{ $conteudo->pivot->level }}" placeholder="nível"
                                                wire:change="atualizarNivel({{ $conteudo->id }}, $event.target.value)"
                                                class="w-20 rounded border border-accent/25 bg-white/[.04] px-2 py-1 text-center text-[.82rem] text-parchment focus:border-accent/50 focus:outline-none">
                                        @endif
                                        <button type="button" wire:click="removerConteudo({{ $conteudo->id }})"
                                            wire:confirm="Remover &quot;{{ addslashes($conteudo->nome) }}&quot; da ficha?"
                                            class="text-[.7rem] text-parchment/35 underline decoration-dotted hover:text-ember">
                                            remover
                                        </button>
                                    </div>
        
                                    {{-- painel "ver tudo" -- descrição + TODOS os campos do item
                                         (não só número/booleano), reaproveitando a mesma partial
                                         "somente leitura" que a tela do Criador já usa pra mostrar
                                         um item de catálogo. Ver docs/decisoes-estruturais.md. --}}
                                    <div x-show="expandido" x-cloak x-transition class="mt-2 border-t border-white/10 pt-2">
                                        @if ($conteudo->descricao)
                                            <p class="mb-2 text-[.82rem] leading-relaxed text-parchment/55">{{ $conteudo->descricao }}</p>
                                        @endif
                                        @foreach ($modulo->campos as $campo)
                                            @include('criador.conteudos.campo-valor', ['campo' => $campo])
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
        
                    {{-- $secoes: Collection agrupada por Modulo::agruparConteudosEmSecoes()
                         -- chave '' (string vazia) = sem campo de ordenação
                         configurado (lista plana); qualquer outra chave vira um
                         <optgroup> (ex: "Nivel: 1"), pra separar visualmente um
                         catálogo grande na hora de escolher. --}}
                    @php
                        $secoes = $conteudosDisponiveisPorModulo[$modulo->id] ?? collect();
                        $totalDisponiveis = $secoes->flatten(1);
                    @endphp
                    @if ($modulo->selecao_unica && $escolhidos->isNotEmpty())
                        {{-- "escolha única" (ex: Raça, Antecedente) -- com 1
                             item já escolhido, esconde o seletor de propósito
                             (não faz sentido oferecer "adicionar mais um" pra
                             um módulo que só aceita 1) -- pra trocar, precisa
                             remover o atual primeiro. --}}
                        <p class="text-[.8rem] italic text-parchment/25">
                            Escolha única -- remova o item acima pra escolher outro.
                        </p>
                    @elseif ($totalDisponiveis->isEmpty())
                        <p class="text-[.8rem] italic text-parchment/25">
                            {{ $escolhidos->isEmpty() ? 'Nenhum item público nesse módulo ainda.' : 'Todos os itens públicos já foram escolhidos.' }}
                        </p>
                    @else
                        <div class="flex flex-wrap items-center gap-2">
                            <select wire:model="novoConteudoId.{{ $modulo->id }}"
                                class="min-w-[180px] flex-1 rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                                <option value="" class="bg-ink">Selecione...</option>
                                @foreach ($secoes as $nomeSecao => $itens)
                                    @if ($nomeSecao === '')
                                        @foreach ($itens as $opcao)
                                            <option value="{{ $opcao->id }}" class="bg-ink">{{ $opcao->nome }}</option>
                                        @endforeach
                                    @else
                                        <optgroup label="{{ $nomeSecao }}" class="bg-ink">
                                            @foreach ($itens as $opcao)
                                                <option value="{{ $opcao->id }}" class="bg-ink">{{ $opcao->nome }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                @endforeach
                            </select>
                            @if ($modulo->usaNivelDoItemEscolhido())
                                <input type="number" min="1" wire:model="novoNivel.{{ $modulo->id }}" placeholder="nível (opcional)"
                                    class="w-32 rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                            @endif
                            <button type="button" wire:click="adicionarConteudo({{ $modulo->id }})"
                                class="shrink-0 rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                                Adicionar
                            </button>
                        </div>
                        @error("novoConteudoId.{$modulo->id}")
                            <p class="mt-1 text-[.75rem] text-ember">{{ $message }}</p>
                        @enderror
            @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
