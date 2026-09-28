<div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded border border-accent/20 bg-ink/60 p-4 backdrop-blur-sm">
        <div class="flex items-center gap-3">
            <a href="{{ route('jogador.personagens.index') }}" class="text-parchment/40 no-underline hover:text-parchment" title="Voltar pra Meus Personagens">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M10 3L5 8l5 5"/></svg>
            </a>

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

        <span class="rounded-full border border-accent/20 bg-accent/10 px-3 py-1 font-heading text-[.62rem] uppercase tracking-wider text-accent/80">
            {{ $ficha->sistema->nome }}
        </span>
    </div>

    @if ($modulosFicha->isEmpty() && $modulosCatalogo->isEmpty())
        <p class="rounded border border-dashed border-parchment/10 p-8 text-center italic text-parchment/30">
            O sistema "{{ $ficha->sistema->nome }}" ainda não tem nenhum módulo definido.
        </p>
    @endif

    {{-- ── atributos (módulos papel=ficha) ── --}}
    @if ($modulosFicha->isNotEmpty())
        <div x-data="{ salvo: false }" x-on:atributos-salvos.window="salvo = true; setTimeout(() => salvo = false, 2000)"
            class="mb-4 rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm">
            @foreach ($modulosFicha as $modulo)
                <div class="mb-5 last:mb-0">
                    <h2 class="mb-3 font-heading text-[.75rem] uppercase tracking-[.15em] text-accent/60">{{ $modulo->nome }}</h2>

                    @if ($modulo->campos->isEmpty())
                        <p class="text-[.8rem] italic text-parchment/25">Nenhum campo definido nesse módulo ainda.</p>
                    @else
                        {{-- posição/tamanho vêm do editor visual do Criador
                             (posicao_x/posicao_y/largura/altura -- ver
                             CamposManager::salvarLayout() e
                             _ficha-layout-editor.blade.php). `grid-column`/
                             `grid-row` em `style` inline de propósito, não
                             classe Tailwind -- x/y/largura/altura são valores
                             GENUINAMENTE dinâmicos por campo (vindos do banco,
                             não um conjunto fechado como largura sozinha
                             era), então não têm como aparecer como texto
                             literal no arquivo fonte pro scanner do Tailwind
                             enxergar (mesma causa-raiz do bug da "borda
                             branca" do painel do jogador -- ver
                             docs/decisoes-estruturais.md). `auto-rows-[70px]`
                             casa com o cellHeight:70 do GridStack no editor,
                             pra a ficha real parecer com o que o Criador viu
                             lá. Abaixo de 640px (.ficha-grid-livre no
                             rpg.css) tudo empilha numa coluna só, mesmo
                             breakpoint do oneColumnSize do editor. --}}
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

            <div class="mt-4 flex items-center gap-3 border-t border-white/10 pt-4">
                <button type="button" wire:click="salvarAtributos"
                    class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-5 py-2 font-heading text-[.68rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                    Salvar Atributos
                </button>
                <span x-show="salvo" x-cloak x-transition class="text-[.8rem] text-emerald-300">Salvo!</span>
            </div>
        </div>
    @endif

    {{-- ── conteúdos escolhidos (módulos papel=catalogo) ── --}}
    @foreach ($modulosCatalogo as $modulo)
        @php $escolhidos = $fichaConteudosPorModulo[$modulo->id] ?? collect(); @endphp
        <div class="mb-4 rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm" wire:key="modulo-catalogo-{{ $modulo->id }}">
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
            @if ($totalDisponiveis->isEmpty())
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
