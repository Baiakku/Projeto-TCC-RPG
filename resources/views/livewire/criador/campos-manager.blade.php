<div class="rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm">
    <div class="mb-4 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.2em] text-accent/50">
        Campos deste Módulo
        <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
    </div>

    @if (session('erro'))
        <x-alert type="error">{{ session('erro') }}</x-alert>
    @endif

    @if ($modulo->ehCatalogo())
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded border border-white/10 bg-white/[.02] px-3.5 py-2.5">
            <label for="ordenarConteudoPorCampoId" class="font-heading text-[.68rem] uppercase tracking-wider text-parchment/50">
                Ordenar itens do catálogo por
            </label>
            <select id="ordenarConteudoPorCampoId" wire:model.live="ordenarConteudoPorCampoId"
                class="min-w-[180px] rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                <option value="" class="bg-ink">Nome (A-Z, padrão)</option>
                @foreach ($camposOrdenacao as $campo)
                    <option value="{{ $campo->id }}" class="bg-ink">{{ $campo->nome }}</option>
                @endforeach
            </select>
            @if ($camposOrdenacao->isEmpty())
                <span class="text-[.78rem] italic text-parchment/25">Nenhum campo elegível ainda (referência e tabela por nível não servem pra ordenar).</span>
            @endif
        </div>
    @endif

    @php
        $tipoLabels = [
            'texto'      => 'Texto',
            'numero'     => 'Número',
            'lista'      => 'Lista de opções',
            'booleano'   => 'Sim / Não',
            'dado'       => 'Dado (ex: 1d6)',
            'referencia' => 'Referência a outro módulo',
        ];

        // 'formula' só aparece pra campos tipo=numero; 'orcamento' só pra
        // tipo=referencia+multiplo DENTRO de um módulo papel=ficha; 'tabela'
        // só pra tipo=numero DENTRO de um módulo papel=catalogo -- o
        // OPOSTO de 'orcamento' (ver CamposManager::validarModoFormula()/
        // validarModoOrcamento()/validarModoTabela()) -- cada bloco
        // (adicionar/editar) monta sua própria lista filtrada a partir
        // deste mapa completo, porque o tipo/multiplo/papel do módulo é
        // diferente em cada um.
        //
        // 'livre' muda de RÓTULO conforme o papel do módulo -- o modo em
        // si ('livre' no banco) e o comportamento são os MESMOS nos dois
        // casos (ninguém calcula nada, o valor é só digitado uma vez e
        // fica -- ver ConteudoController::montarDataJson()), só que QUEM
        // digita muda: num módulo papel=ficha é o JOGADOR, na própria
        // ficha dele, podendo mudar quando quiser; num módulo papel=
        // catalogo é o CRIADOR, ao cadastrar o item (ex: o Nível de uma
        // Magia) -- o jogador nunca tem acesso nenhum pra editar um
        // ModuloConteudo, então esse valor já fica travado (o "hardcode"
        // que foi pedido já existe, só o texto "(jogador digita)" estava
        // enganando, sobrado do caso papel=ficha).
        $modoLabelsTodos = [
            'livre'     => $modulo->ehCatalogo() ? 'Fixo (você define ao cadastrar o item)' : 'Livre (jogador digita)',
            'formula'   => 'Fórmula (calculado)',
            'orcamento' => 'Orçamento de pontos',
            'tabela'    => 'Tabela por nível',
        ];

    @endphp

    @if ($modulo->ehFicha() && $campos->isNotEmpty())
        <a href="{{ route('criador.sistemas.layout-ficha', $modulo->sistema) }}"
            class="mb-5 flex items-center justify-between rounded border border-accent/20 bg-accent/[.04] px-4 py-3 no-underline transition-colors hover:border-accent/40">
            <span class="text-[.85rem] text-parchment/70">
                Pra arrastar/redimensionar como estes campos aparecem na ficha, use a tela de <strong class="text-accent">Layout da Ficha</strong>.
            </span>
            <span class="font-heading text-[.65rem] uppercase tracking-wider text-accent">Abrir →</span>
        </a>
    @endif

    @if ($campos->isEmpty())
        <p class="mb-5 rounded border border-dashed border-parchment/10 p-5 text-center text-[.9rem] italic text-parchment/30">
            Nenhum campo definido ainda. Adicione o primeiro abaixo.
        </p>
    @else
        <div class="mb-5 flex flex-col gap-2">
            @foreach ($campos as $campo)
                <div wire:key="campo-{{ $campo->id }}"
                     class="rounded border border-white/10 bg-white/[.02] p-3.5">

                    @if ($editandoId === $campo->id)
                        {{-- ── modo edição inline ── --}}
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="text" wire:model="editNome" placeholder="Nome do campo"
                                class="min-w-[140px] flex-1 rounded border border-accent/30 bg-white/[.04] px-3 py-1.5 text-[.88rem] text-parchment focus:border-accent/50 focus:outline-none">

                            <select wire:model.live="editTipo"
                                class="rounded border border-accent/30 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                                @foreach ($tipoLabels as $valor => $label)
                                    <option value="{{ $valor }}" class="bg-ink">{{ $label }}</option>
                                @endforeach
                            </select>

                            <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                                <input type="checkbox" wire:model="editNecessario" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                                Obrigatório
                            </label>

                            @if ($editTipo === 'lista')
                                <input type="text" wire:model="editOpcoes" placeholder="opção 1, opção 2, opção 3..."
                                    class="w-full rounded border border-accent/30 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                            @endif

                            @if ($editTipo === 'referencia')
                                <select wire:model.live="editReferenciaModuloId"
                                    class="rounded border border-accent/30 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                                    <option value="" class="bg-ink">Referencia qual módulo?</option>
                                    @foreach ($modulosDisponiveis as $moduloOpcao)
                                        <option value="{{ $moduloOpcao->id }}" class="bg-ink">{{ $moduloOpcao->nome }}</option>
                                    @endforeach
                                </select>
                                <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                                    <input type="checkbox" wire:model.live="editMultiplo" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                                    Permite mais de um
                                </label>
                                @if ($editMultiplo && $modulo->ehFicha() && $editModo !== 'orcamento')
                                    {{-- mutuamente exclusivo com modo=orcamento (ver
                                         CamposManager::validarQuantificavel()) --}}
                                    <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                                        <input type="checkbox" wire:model="editQuantificavel" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                                        Quantidade por item (ex: 3 poções)
                                    </label>
                                @endif
                                @error('editReferenciaModuloId') <span class="w-full text-[.75rem] text-red-400">{{ $message }}</span> @enderror
                                @error('editQuantificavel') <span class="w-full text-[.75rem] text-red-400">{{ $message }}</span> @enderror
                            @endif

                            @php
                                // 'formula' com tipo=numero em QUALQUER papel; 'tabela'
                                // só com tipo=numero num módulo papel=catalogo (ver
                                // validarModoTabela()); 'orcamento' só com
                                // tipo=referencia+multiplo dentro de um módulo
                                // papel=ficha (ver validarModoOrcamento()) -- o oposto
                                // de tabela.
                                $editModoOpcoes = match (true) {
                                    $editTipo === 'numero' && $modulo->ehCatalogo() => collect($modoLabelsTodos)->only(['livre', 'formula', 'tabela']),
                                    $editTipo === 'numero' => collect($modoLabelsTodos)->only(['livre', 'formula']),
                                    $editTipo === 'referencia' && $editMultiplo && $modulo->ehFicha() => collect($modoLabelsTodos)->only(['livre', 'orcamento']),
                                    default => null,
                                };
                            @endphp

                            @if ($editModoOpcoes)
                                <select wire:model.live="editModo"
                                    class="rounded border border-accent/30 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                                    @foreach ($editModoOpcoes as $valor => $label)
                                        <option value="{{ $valor }}" class="bg-ink">{{ $label }}</option>
                                    @endforeach
                                </select>

                                @if ($editModo === 'formula')
                                    <textarea wire:model="editFormula" rows="2" placeholder="ex: piso((destreza - 10) / 2)"
                                        class="w-full rounded border border-accent/30 bg-white/[.04] px-3 py-1.5 font-mono text-[.82rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none"></textarea>
                                    @if ($modulo->ehFicha())
                                        {{-- só faz sentido "destravar" numa ficha (o JOGADOR decide se
                                             usa a sugestão ou digita outra coisa) -- item de catálogo não
                                             tem jogador nenhum preenchendo, é sempre calculado. --}}
                                        <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                                            <input type="checkbox" wire:model="editFormulaTravada" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                                            Travar valor (jogador não digita por cima)
                                        </label>
                                    @endif
                                    @error('editFormula') <span class="w-full text-[.75rem] text-red-400">{{ $message }}</span> @enderror
                                    @if ($variaveisDisponiveis->isNotEmpty())
                                        <p class="w-full text-[.72rem] text-parchment/30">
                                            Nomes disponíveis: {{ $variaveisDisponiveis->pluck('slug')->implode(', ') }}
                                        </p>
                                    @endif
                                    @if ($modulo->ehFicha())
                                        <p class="w-full text-[.72rem] text-parchment/30">
                                            Também disponível: <code>nivel</code> (nível total do personagem, soma de todas as classes)
                                        </p>
                                        @if ($slugsConteudoDoSistema->isNotEmpty())
                                            <p class="w-full text-[.72rem] text-parchment/30">
                                                E, se a ficha tiver escolhido o conteúdo correspondente: {{ $slugsConteudoDoSistema->implode(', ') }}
                                            </p>
                                        @endif
                                    @endif
                                @elseif ($editModo === 'tabela')
                                    <p class="w-full text-[.72rem] text-parchment/30">
                                        Cada item deste módulo vai definir sua própria tabela nível→valor
                                        (ex: espaços de magia por nível de personagem) na tela de criar/editar
                                        o item -- não aqui na definição do campo.
                                    </p>
                                @elseif ($editModo === 'orcamento')
                                    <input type="number" min="1" wire:model="editOrcamentoMaximo" placeholder="Máximo de pontos (ex: 7)"
                                        class="w-full rounded border border-accent/30 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                                    @error('editOrcamentoMaximo') <span class="w-full text-[.75rem] text-red-400">{{ $message }}</span> @enderror

                                    <select wire:model="editOrcamentoCampoCustoId"
                                        class="w-full rounded border border-accent/30 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                                        <option value="" class="bg-ink">Qual campo do módulo referenciado é o custo de cada item?</option>
                                        @foreach ($camposCustoEdit as $campoCustoOpcao)
                                            <option value="{{ $campoCustoOpcao->id }}" class="bg-ink">{{ $campoCustoOpcao->nome }}</option>
                                        @endforeach
                                    </select>
                                    @if (! $editReferenciaModuloId)
                                        <p class="w-full text-[.72rem] italic text-parchment/30">Escolha o módulo referenciado acima primeiro.</p>
                                    @elseif ($camposCustoEdit->isEmpty())
                                        <p class="w-full text-[.72rem] italic text-parchment/30">O módulo referenciado não tem nenhum campo numérico ainda pra usar como custo.</p>
                                    @endif
                                    @error('editOrcamentoCampoCustoId') <span class="w-full text-[.75rem] text-red-400">{{ $message }}</span> @enderror
                                @endif
                                @error('editModo') <span class="w-full text-[.75rem] text-red-400">{{ $message }}</span> @enderror
                            @endif

                            @if ($editTipo === 'numero' && $modulo->ehFicha())
                                {{-- independente de modo (livre ou fórmula) -- "atual" é gasto/
                                     recuperado durante a sessão, separado do "máximo" digitado
                                     ou calculado. Só em módulo ficha (item de catálogo não tem
                                     sessão de jogo nenhuma pra gastar recurso). --}}
                                <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                                    <input type="checkbox" wire:model="editRastreiaAtual" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                                    Rastreia valor atual (além do máximo)
                                </label>
                                @error('editRastreiaAtual') <span class="w-full text-[.75rem] text-red-400">{{ $message }}</span> @enderror
                            @endif

                            @if ($editTipo === 'dado' && $modulo->ehFicha())
                                <select wire:model="editDadoCombinadoId"
                                    class="w-full rounded border border-accent/30 bg-white/[.04] px-2.5 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                                    <option value="" class="bg-ink">Combinar com outro dado ao rolar (opcional)</option>
                                    @foreach ($camposDadoEdit as $campoDadoOpcao)
                                        <option value="{{ $campoDadoOpcao->id }}" class="bg-ink">{{ $campoDadoOpcao->nome }}</option>
                                    @endforeach
                                </select>
                                @if ($camposDadoEdit->isEmpty())
                                    <p class="w-full text-[.72rem] italic text-parchment/30">Nenhum outro campo tipo Dado neste sistema ainda pra combinar.</p>
                                @endif
                                @error('editDadoCombinadoId') <span class="w-full text-[.75rem] text-red-400">{{ $message }}</span> @enderror
                            @endif

                            @php
                                // Só != null quando o <select> de tipo está com um
                                // valor DIFERENTE do original E já existe algo
                                // preenchido (ver CamposManager::
                                // dadosAfetadosPelaTrocaDeTipo()) -- não bloqueia a
                                // troca, só avisa da consequência antes de salvar.
                                // Str::plural() é só inglês (não conhece a troca
                                // "-m" -> "-ns" do português) -- "item"/2 vira
                                // "items" (errado) e "personagem"/2 vira
                                // "personagems" (errado); plural manual aqui.
                                $mensagemAvisoTipo = null;
                                if ($qtdAfetadaPelaTrocaDeTipo > 0) {
                                    $alvo = $modulo->ehCatalogo()
                                        ? "{$qtdAfetadaPelaTrocaDeTipo} " . ($qtdAfetadaPelaTrocaDeTipo === 1 ? 'item' : 'itens') . ' do catálogo'
                                        : 'a ficha de ' . $qtdAfetadaPelaTrocaDeTipo . ' ' . ($qtdAfetadaPelaTrocaDeTipo === 1 ? 'personagem' : 'personagens');
                                    $salvarDeNovo = $modulo->ehCatalogo() ? 'algum desses itens for salvo' : 'a ficha for salva';
                                    $mensagemAvisoTipo = "Mudar de \"{$tipoLabels[$editTipoOriginal]}\" pra \"{$tipoLabels[$editTipo]}\" vai fazer o valor já preenchido em {$alvo} parar de aparecer certo -- esse valor se perde assim que {$salvarDeNovo} de novo. Quer continuar mesmo assim?";
                                }
                            @endphp

                            @if ($mensagemAvisoTipo)
                                <p class="w-full rounded border border-ember/30 bg-ember/10 px-3 py-2 text-[.78rem] text-ember">
                                    {{ $mensagemAvisoTipo }}
                                </p>
                            @endif

                            <div class="ml-auto flex gap-2">
                                <button
                                    @if ($mensagemAvisoTipo) wire:confirm="{{ $mensagemAvisoTipo }}" @endif
                                    wire:click="salvarEdicao"
                                    class="rounded border border-accent/50 bg-accent/15 px-3 py-1 font-heading text-[.62rem] uppercase tracking-wider text-accent hover:bg-accent/25">
                                    Salvar
                                </button>
                                <button wire:click="cancelarEdicao"
                                    class="rounded border border-white/15 px-3 py-1 font-heading text-[.62rem] uppercase tracking-wider text-parchment/50 hover:text-parchment">
                                    Cancelar
                                </button>
                            </div>
                        </div>
                    @else
                        {{-- ── modo exibição ── --}}
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="flex flex-col gap-0.5">
                                <button wire:click="mover({{ $campo->id }}, 'up')" title="Mover pra cima"
                                    class="flex h-3.5 w-3.5 items-center justify-center text-parchment/25 hover:text-parchment/60">
                                    <svg viewBox="0 0 10 6" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M1 5l4-4 4 4"/></svg>
                                </button>
                                <button wire:click="mover({{ $campo->id }}, 'down')" title="Mover pra baixo"
                                    class="flex h-3.5 w-3.5 items-center justify-center text-parchment/25 hover:text-parchment/60">
                                    <svg viewBox="0 0 10 6" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M1 1l4 4 4-4"/></svg>
                                </button>
                            </div>

                            <div class="min-w-0 flex-1">
                                <span class="text-[.9rem] text-parchment">{{ $campo->nome }}</span>
                                @if ($campo->necessario)
                                    <span class="ml-1.5 text-[.7rem] text-ember/70">*obrigatório</span>
                                @endif
                            </div>

                            <span class="rounded-full border border-accent/20 bg-accent/10 px-2.5 py-0.5 font-heading text-[.6rem] uppercase tracking-wider text-accent/80">
                                {{ $tipoLabels[$campo->tipo] ?? $campo->tipo }}
                            </span>

                            @if ($campo->tipo === 'lista' && $campo->opcoes_json)
                                <span class="text-[.75rem] text-parchment/30">{{ implode(' · ', $campo->opcoes_json) }}</span>
                            @endif

                            @if ($campo->tipo === 'referencia')
                                <span class="text-[.75rem] text-parchment/30">
                                    → {{ $campo->referenciaModulo?->nome ?? '?' }}{{ $campo->multiplo ? ' (múltiplo)' : '' }}
                                </span>
                            @endif

                            @if ($campo->ehFormula())
                                <span class="rounded-full border border-lore/25 bg-lore/10 px-2.5 py-0.5 font-heading text-[.6rem] uppercase tracking-wider text-lore/80">
                                    {{ $campo->formula_travada ? 'Calculado' : 'Calculado (editável)' }}
                                </span>
                                <span class="max-w-[220px] truncate text-[.72rem] text-parchment/30" title="{{ $campo->formula }}">
                                    {{ $campo->formula }}
                                </span>
                            @endif

                            @if ($campo->ehOrcamento())
                                <span class="rounded-full border border-lore/25 bg-lore/10 px-2.5 py-0.5 font-heading text-[.6rem] uppercase tracking-wider text-lore/80">
                                    Orçamento: {{ $campo->orcamento_maximo }} pts
                                </span>
                                <span class="text-[.72rem] text-parchment/30">
                                    custo em "{{ $campo->orcamentoCampoCusto?->nome ?? '?' }}"
                                </span>
                            @endif

                            @if ($campo->ehTabela())
                                <span class="rounded-full border border-lore/25 bg-lore/10 px-2.5 py-0.5 font-heading text-[.6rem] uppercase tracking-wider text-lore/80">
                                    Tabela por nível
                                </span>
                            @endif

                            @if ($campo->dado_combinado_id)
                                <span class="text-[.72rem] text-parchment/30">
                                    combinado com "{{ $campo->dadoCombinado?->nome ?? '?' }}" ao rolar
                                </span>
                            @endif

                            <div class="ml-auto flex items-center gap-1.5">
                                <button wire:click="editar({{ $campo->id }})" title="Editar"
                                    class="flex h-7 w-7 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-white/5 hover:text-parchment">
                                    <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-3.5 w-3.5">
                                        <path d="M8.5 2l2.5 2.5-7 7H1.5v-2.5l7-7z"/>
                                    </svg>
                                </button>
                                <button wire:click="excluir({{ $campo->id }})" title="Excluir"
                                    wire:confirm="Excluir este campo?"
                                    class="flex h-7 w-7 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-ember/15 hover:text-ember">
                                    <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5" class="h-3.5 w-3.5">
                                        <path d="M2 4h9M4.5 4V2.5h4V4M4 4l.7 6.5h3.6L9 4"/>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- ── adicionar novo campo ── --}}
    <div class="rounded border border-dashed border-accent/25 p-4">
        <div class="mb-3 font-heading text-[.68rem] uppercase tracking-wider text-parchment/40">Adicionar Campo</div>
        <div class="flex flex-wrap items-center gap-2">
            <input type="text" wire:model="novoNome" placeholder="Nome (ex: Dano, Alcance, Escola)"
                class="min-w-[160px] flex-1 rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">

            <select wire:model.live="novoTipo"
                class="rounded border border-accent/25 bg-white/[.04] px-2.5 py-2 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                @foreach ($tipoLabels as $valor => $label)
                    <option value="{{ $valor }}" class="bg-ink">{{ $label }}</option>
                @endforeach
            </select>

            <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                <input type="checkbox" wire:model="novoNecessario" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                Obrigatório
            </label>

            @if ($novoTipo === 'lista')
                <input type="text" wire:model="novoOpcoes" placeholder="opção 1, opção 2, opção 3..."
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
            @endif

            @if ($novoTipo === 'referencia')
                <select wire:model.live="novoReferenciaModuloId"
                    class="rounded border border-accent/25 bg-white/[.04] px-2.5 py-2 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                    <option value="" class="bg-ink">Referencia qual módulo?</option>
                    @foreach ($modulosDisponiveis as $moduloOpcao)
                        <option value="{{ $moduloOpcao->id }}" class="bg-ink">{{ $moduloOpcao->nome }}</option>
                    @endforeach
                </select>
                <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                    <input type="checkbox" wire:model.live="novoMultiplo" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                    Permite mais de um
                </label>
                @if ($novoMultiplo && $modulo->ehFicha() && $novoModo !== 'orcamento')
                    <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                        <input type="checkbox" wire:model="novoQuantificavel" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                        Quantidade por item (ex: 3 poções)
                    </label>
                @endif
                @error('novoReferenciaModuloId') <span class="w-full text-[.78rem] text-red-400">{{ $message }}</span> @enderror
                @error('novoQuantificavel') <span class="w-full text-[.78rem] text-red-400">{{ $message }}</span> @enderror
            @endif

            @php
                $novoModoOpcoes = match (true) {
                    $novoTipo === 'numero' && $modulo->ehCatalogo() => collect($modoLabelsTodos)->only(['livre', 'formula', 'tabela']),
                    $novoTipo === 'numero' => collect($modoLabelsTodos)->only(['livre', 'formula']),
                    $novoTipo === 'referencia' && $novoMultiplo && $modulo->ehFicha() => collect($modoLabelsTodos)->only(['livre', 'orcamento']),
                    default => null,
                };
            @endphp

            @if ($novoModoOpcoes)
                <select wire:model.live="novoModo"
                    class="rounded border border-accent/25 bg-white/[.04] px-2.5 py-2 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                    @foreach ($novoModoOpcoes as $valor => $label)
                        <option value="{{ $valor }}" class="bg-ink">{{ $label }}</option>
                    @endforeach
                </select>

                @if ($novoModo === 'formula')
                    <textarea wire:model="novoFormula" rows="2" placeholder="ex: piso((destreza - 10) / 2)"
                        class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 font-mono text-[.82rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none"></textarea>
                    @if ($modulo->ehFicha())
                        {{-- só faz sentido "destravar" numa ficha (o JOGADOR decide se usa a
                             sugestão ou digita outra coisa) -- item de catálogo não tem
                             jogador nenhum preenchendo, é sempre calculado. --}}
                        <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                            <input type="checkbox" wire:model="novoFormulaTravada" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                            Travar valor (jogador não digita por cima)
                        </label>
                    @endif
                    @error('novoFormula') <span class="w-full text-[.78rem] text-red-400">{{ $message }}</span> @enderror
                    @if ($variaveisDisponiveis->isNotEmpty())
                        <p class="w-full text-[.72rem] text-parchment/30">
                            Nomes disponíveis: {{ $variaveisDisponiveis->pluck('slug')->implode(', ') }}
                        </p>
                    @endif
                    @if ($modulo->ehFicha())
                        <p class="w-full text-[.72rem] text-parchment/30">
                            Também disponível: <code>nivel</code> (nível total do personagem, soma de todas as classes)
                        </p>
                        @if ($slugsConteudoDoSistema->isNotEmpty())
                            <p class="w-full text-[.72rem] text-parchment/30">
                                E, se a ficha tiver escolhido o conteúdo correspondente: {{ $slugsConteudoDoSistema->implode(', ') }}
                            </p>
                        @endif
                    @endif
                @elseif ($novoModo === 'tabela')
                    <p class="w-full text-[.72rem] text-parchment/30">
                        Cada item deste módulo vai definir sua própria tabela nível→valor
                        (ex: espaços de magia por nível de personagem) na tela de criar/editar
                        o item -- não aqui na definição do campo.
                    </p>
                @elseif ($novoModo === 'orcamento')
                    <input type="number" min="1" wire:model="novoOrcamentoMaximo" placeholder="Máximo de pontos (ex: 7)"
                        class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                    @error('novoOrcamentoMaximo') <span class="w-full text-[.78rem] text-red-400">{{ $message }}</span> @enderror

                    <select wire:model="novoOrcamentoCampoCustoId"
                        class="w-full rounded border border-accent/25 bg-white/[.04] px-2.5 py-2 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                        <option value="" class="bg-ink">Qual campo do módulo referenciado é o custo de cada item?</option>
                        @foreach ($camposCustoNovo as $campoCustoOpcao)
                            <option value="{{ $campoCustoOpcao->id }}" class="bg-ink">{{ $campoCustoOpcao->nome }}</option>
                        @endforeach
                    </select>
                    @if (! $novoReferenciaModuloId)
                        <p class="w-full text-[.72rem] italic text-parchment/30">Escolha o módulo referenciado acima primeiro.</p>
                    @elseif ($camposCustoNovo->isEmpty())
                        <p class="w-full text-[.72rem] italic text-parchment/30">O módulo referenciado não tem nenhum campo numérico ainda pra usar como custo.</p>
                    @endif
                    @error('novoOrcamentoCampoCustoId') <span class="w-full text-[.78rem] text-red-400">{{ $message }}</span> @enderror
                @endif
                @error('novoModo') <span class="w-full text-[.78rem] text-red-400">{{ $message }}</span> @enderror
            @endif

            @if ($novoTipo === 'numero' && $modulo->ehFicha())
                <label class="flex items-center gap-1.5 text-[.8rem] text-parchment/50">
                    <input type="checkbox" wire:model="novoRastreiaAtual" class="rounded border-white/20 bg-white/5 text-accent focus:ring-accent/30">
                    Rastreia valor atual (além do máximo)
                </label>
                @error('novoRastreiaAtual') <span class="w-full text-[.78rem] text-red-400">{{ $message }}</span> @enderror
            @endif

            @if ($novoTipo === 'dado' && $modulo->ehFicha())
                <select wire:model="novoDadoCombinadoId"
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-2.5 py-2 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                    <option value="" class="bg-ink">Combinar com outro dado ao rolar (opcional)</option>
                    @foreach ($camposDadoNovo as $campoDadoOpcao)
                        <option value="{{ $campoDadoOpcao->id }}" class="bg-ink">{{ $campoDadoOpcao->nome }}</option>
                    @endforeach
                </select>
                @if ($camposDadoNovo->isEmpty())
                    <p class="w-full text-[.72rem] italic text-parchment/30">Nenhum outro campo tipo Dado neste sistema ainda pra combinar.</p>
                @endif
                @error('novoDadoCombinadoId') <span class="w-full text-[.78rem] text-red-400">{{ $message }}</span> @enderror
            @endif

            @error('novoNome')
                <span class="w-full text-[.78rem] text-red-400">{{ $message }}</span>
            @enderror

            <button wire:click="adicionar"
                class="ml-auto rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-2 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                + Adicionar
            </button>
        </div>
    </div>
</div>
