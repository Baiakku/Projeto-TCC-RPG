<div>
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="relative min-w-[200px] flex-1">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-parchment/30"
                 viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.5">
                <circle cx="6" cy="6" r="4"/><path d="M10 10l2.5 2.5" stroke-linecap="round"/>
            </svg>
            <input
                type="text" wire:model.live.debounce.300ms="busca" autocomplete="off"
                placeholder="Buscar notas..."
                class="w-full rounded border border-accent/20 bg-white/[.04] py-2 pl-9 pr-3 text-parchment placeholder:text-parchment/25 transition-colors focus:border-accent/40 focus:outline-none focus:ring-2 focus:ring-accent/10"
            >
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ([null => 'Todas', 'favoritas' => 'Favoritas', 'fixadas' => 'Fixadas'] as $valor => $label)
                <button type="button" wire:click="filtrar({{ $valor ? "'{$valor}'" : 'null' }})"
                    @class([
                        'rounded-full border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors',
                        'border-accent/50 bg-accent/15 text-accent' => $filtro == $valor,
                        'border-white/10 text-parchment/40 hover:border-white/20 hover:text-parchment/70' => $filtro != $valor,
                    ])>
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if ($tiposExistentes->isNotEmpty())
            <select wire:model.live="tipoFiltro"
                class="rounded border border-white/10 bg-white/[.03] px-2.5 py-1.5 text-[.8rem] text-parchment/60 focus:border-accent/40 focus:outline-none">
                <option value="" class="bg-ink">Todos os tipos</option>
                @foreach ($tiposExistentes as $t)
                    <option value="{{ $t }}" class="bg-ink">{{ ucfirst($t) }}</option>
                @endforeach
            </select>
        @endif

        <button type="button" wire:click="$toggle('todosPerfis')"
            @class([
                'ml-auto rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors',
                'border-gold/50 bg-gold/15 text-gold' => $todosPerfis,
                'border-white/10 text-parchment/40 hover:border-white/20 hover:text-parchment/70' => ! $todosPerfis,
            ])>
            {{ $todosPerfis ? 'Todos os perfis' : 'Só ' . ucfirst($contextoPagina) }}
        </button>
        <button type="button" wire:click="nova"
            class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
            + Nova Nota
        </button>
    </div>

    <div class="mb-4">
        <div class="mb-1.5 flex items-center justify-between">
            <span class="text-[.7rem] uppercase tracking-wider text-parchment/30">Pastas <span class="normal-case text-parchment/20">(arraste uma nota pra mover)</span></span>
            <button type="button" wire:click="iniciarCriacaoPasta" title="Nova pasta de topo"
                class="flex h-5 w-5 items-center justify-center rounded text-parchment/40 transition-colors hover:bg-white/[.06] hover:text-parchment/70">
                <svg class="h-3.5 w-3.5" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7 2v10M2 7h10" stroke-linecap="round"/></svg>
            </button>
        </div>

        <div class="max-h-44 overflow-y-auto rounded border border-accent/15 bg-ink/40 p-1.5">
            <button type="button" wire:click="filtrarPorPasta(null)"
                @class([
                    'block w-full rounded px-1.5 py-1.5 text-left text-[.8rem] transition-colors',
                    'bg-accent/10 text-accent' => $pastaFiltro === null,
                    'text-parchment/55 hover:bg-white/[.04] hover:text-parchment/80' => $pastaFiltro !== null,
                ])>
                Todas
            </button>

            <button type="button" wire:click="filtrarPorPasta('sem_pasta')"
                ondragover="event.preventDefault()"
                ondragenter="event.currentTarget.classList.add('ring-1','ring-accent/50')"
                ondragleave="event.currentTarget.classList.remove('ring-1','ring-accent/50')"
                wire:drop.prevent="moverNotaParaPasta($event.dataTransfer.getData('text/plain'), null)"
                @class([
                    'block w-full rounded px-1.5 py-1.5 text-left text-[.8rem] transition-colors',
                    'bg-accent/10 text-accent' => $pastaFiltro === 'sem_pasta',
                    'text-parchment/55 hover:bg-white/[.04] hover:text-parchment/80' => $pastaFiltro !== 'sem_pasta',
                ])>
                Sem pasta ({{ $notasSemPastaCount }})
            </button>

            @foreach ($pastasRaiz as $pasta)
                @include('livewire.partials.pasta-item', ['pasta' => $pasta, 'nivel' => 0])
            @endforeach

            @if ($criandoPasta && $criandoPastaEmId === null)
                <div class="flex items-center gap-1.5 py-1 pl-1.5">
                    <input type="text" wire:model="novaPastaNome" autofocus
                        wire:keydown.enter="criarPasta"
                        wire:keydown.escape="$set('criandoPasta', false)"
                        placeholder="Nome da pasta..."
                        class="w-36 rounded border border-accent/30 bg-white/[.04] px-2 py-1 text-[.78rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                    <button type="button" wire:click="criarPasta" class="text-accent hover:text-gold-light">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7.5l3 3 5-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                </div>
            @endif
        </div>
    </div>

    <div class="flex h-[72vh] gap-4">

        <div class="flex w-72 flex-shrink-0 flex-col overflow-y-auto rounded border border-accent/20 bg-ink/60 p-2 backdrop-blur-sm">
            @forelse ($notas as $nota)
                <div
                    wire:key="nota-{{ $nota->id }}"
                    wire:click="selecionar({{ $nota->id }})"
                    draggable="true"
                    ondragstart="event.dataTransfer.setData('text/plain', '{{ $nota->id }}')"
                    @class([
                        'group flex cursor-pointer items-start gap-2 rounded px-2.5 py-2 text-[.85rem] transition-colors',
                        'bg-accent/10 text-parchment' => $notaSelecionadaId === $nota->id,
                        'text-parchment/55 hover:bg-white/[.04] hover:text-parchment/80' => $notaSelecionadaId !== $nota->id,
                    ])
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 truncate">
                            @if ($nota->fixada)
                                <svg class="h-3 w-3 flex-shrink-0 text-gold" viewBox="0 0 16 16" fill="currentColor">
                                    <path d="M8 1.5C5.8 1.5 4 3.3 4 5.5c0 3 4 9 4 9s4-6 4-9c0-2.2-1.8-4-4-4z"/>
                                </svg>
                            @endif
                            <span class="truncate">{{ $nota->titulo }}</span>
                        </div>
                        <div class="mt-0.5 flex items-center gap-1.5 truncate text-[.72rem] text-parchment/30">
                            @if ($todosPerfis)
                                <span class="rounded border border-white/10 px-1 uppercase">{{ $nota->contexto }}</span>
                            @endif
                            @if ($nota->pasta && in_array($pastaFiltro, [null, 'sem_pasta'], true))
                                <span class="truncate rounded border border-white/10 px-1">{{ $nota->pasta->nome }}</span>
                            @endif
                            <span>{{ $nota->updated_at->diffForHumans() }}</span>
                        </div>
                    </div>
                    <button type="button"
                        wire:click.stop="confirmarExclusao({{ $nota->id }}, '{{ addslashes($nota->titulo) }}')"
                        class="flex-shrink-0 text-transparent transition-colors group-hover:text-parchment/30 hover:!text-ember">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path d="M2 4h9M4.5 4V2.5h4V4M4 4l.7 6.5h3.6L9 4"/>
                        </svg>
                    </button>
                </div>
            @empty
                <p class="p-4 text-center text-[.8rem] italic text-parchment/25">
                    {{ $busca || $filtro || $tipoFiltro || $pastaFiltro !== null ? 'Nenhuma nota encontrada.' : 'Nenhuma nota ainda. Clique em + para criar.' }}
                </p>
            @endforelse
        </div>

        <div class="flex flex-1 flex-col overflow-y-auto rounded border border-accent/20 bg-ink/60 backdrop-blur-sm">
            @if ($notaSelecionada)
                <div class="flex items-center justify-between gap-3 border-b border-accent/15 p-3">
                    <input type="text" wire:model.blur="titulo"
                        class="flex-1 bg-transparent font-heading text-lg text-parchment focus:outline-none"
                        placeholder="Título da nota">

                    <div class="flex flex-shrink-0 items-center gap-1.5">
                        <button wire:click="alternarFavorita({{ $notaSelecionada->id }})" title="Favoritar"
                            class="flex h-8 w-8 items-center justify-center rounded transition-colors {{ $notaSelecionada->favorita ? 'text-gold' : 'text-parchment/30 hover:text-parchment/60' }}">
                            <svg class="h-4 w-4" viewBox="0 0 16 16" fill="{{ $notaSelecionada->favorita ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.3">
                                <path d="M8 1l2 4.6 5 .6-3.7 3.4.9 5-4.2-2.5L3.8 14.6l.9-5L1 6.2l5-.6z"/>
                            </svg>
                        </button>
                        <button wire:click="alternarFixada({{ $notaSelecionada->id }})" title="Fixar no topo"
                            class="flex h-8 w-8 items-center justify-center rounded transition-colors {{ $notaSelecionada->fixada ? 'text-gold' : 'text-parchment/30 hover:text-parchment/60' }}">
                            <svg class="h-4 w-4" viewBox="0 0 16 16" fill="{{ $notaSelecionada->fixada ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.3">
                                <path d="M8 1.5C5.8 1.5 4 3.3 4 5.5c0 3 4 9 4 9s4-6 4-9c0-2.2-1.8-4-4-4z"/>
                                <circle cx="8" cy="5.5" r="1.4" fill="{{ $notaSelecionada->fixada ? '#0A0A0F' : 'none' }}"/>
                            </svg>
                        </button>
                        <button wire:click="$set('modoVisualizacao', {{ $modoVisualizacao ? 'false' : 'true' }})"
                            class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:text-parchment">
                            {{ $modoVisualizacao ? 'Editar' : 'Visualizar' }}
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 border-b border-accent/10 px-3 py-2 text-[.78rem]">
                    <select wire:model.blur="visibilidade"
                        class="rounded border border-white/10 bg-white/[.03] px-2 py-1 text-parchment/60 focus:border-accent/40 focus:outline-none">
                        <option value="privada" class="bg-ink">Privada</option>
                        <option value="jogadores" class="bg-ink">Jogadores</option>
                        <option value="mestre" class="bg-ink">Mestre</option>
                        <option value="publico" class="bg-ink">Pública</option>
                    </select>

                    <select wire:model.blur="campanhaId"
                        class="rounded border border-white/10 bg-white/[.03] px-2 py-1 text-parchment/60 focus:border-accent/40 focus:outline-none">
                        <option value="" class="bg-ink">Sem campanha</option>
                        @foreach ($campanhas as $c)
                            <option value="{{ $c->id }}" class="bg-ink">{{ $c->nome }}</option>
                        @endforeach
                    </select>

                    <select wire:model.blur="pastaId"
                        class="rounded border border-white/10 bg-white/[.03] px-2 py-1 text-parchment/60 focus:border-accent/40 focus:outline-none">
                        <option value="" class="bg-ink">Sem pasta</option>
                        @foreach ($pastasParaSelecao as $p)
                            <option value="{{ $p['id'] }}" class="bg-ink">{{ $p['label'] }}</option>
                        @endforeach
                    </select>

                    <select wire:model.blur="contexto"
                        class="rounded border border-white/10 bg-white/[.03] px-2 py-1 text-parchment/60 focus:border-accent/40 focus:outline-none">
                        <option value="pessoal" class="bg-ink">Pessoal</option>
                        <option value="mestre" class="bg-ink">Mestre</option>
                        <option value="jogador" class="bg-ink">Jogador</option>
                        <option value="criador" class="bg-ink">Criador</option>
                    </select>

                    <input type="text" wire:model.blur="tipo" list="tipos-datalist"
                        placeholder="Tipo (NPC, Cidade...)"
                        class="w-40 rounded border border-white/10 bg-white/[.03] px-2 py-1 text-parchment/60 placeholder:text-parchment/25 focus:border-accent/40 focus:outline-none">
                    <datalist id="tipos-datalist">
                        @foreach ($tiposExistentes as $t)
                            <option value="{{ $t }}">
                        @endforeach
                    </datalist>
                </div>

                <div class="flex flex-wrap items-center gap-2 border-b border-accent/10 px-3 py-2 text-[.78rem]">
                    <span class="text-parchment/30">Referência:</span>

                    <select wire:model.live="entidadeTipo"
                        class="rounded border border-white/10 bg-white/[.03] px-2 py-1 text-parchment/60 focus:border-accent/40 focus:outline-none">
                        <option value="" class="bg-ink">Nenhuma</option>
                        @foreach ($tiposReferenciaveis as $classe => $info)
                            <option value="{{ $classe }}" class="bg-ink">{{ $info['label'] }}</option>
                        @endforeach
                    </select>

                    @if ($entidadeTipo)
                        <select wire:model.blur="entidadeId"
                            class="rounded border border-white/10 bg-white/[.03] px-2 py-1 text-parchment/60 focus:border-accent/40 focus:outline-none">
                            <option value="" class="bg-ink">Selecione...</option>
                            @forelse ($registrosDisponiveis as $registro)
                                <option value="{{ $registro->id }}" class="bg-ink">
                                    {{ $registro->{$campoLabelRegistro} }}
                                </option>
                            @empty
                                <option value="" disabled class="bg-ink">Nenhum registro disponível</option>
                            @endforelse
                        </select>

                        @if ($entidadeId)
                            <button type="button" wire:click="removerReferencia"
                                class="text-parchment/30 transition-colors hover:text-ember" title="Remover referência">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 2l8 8M10 2l-8 8"/></svg>
                            </button>
                        @endif
                    @endif
                </div>

                <div class="flex-1 overflow-y-auto p-5">
                    @if ($modoVisualizacao)
                        <div class="prose prose-invert prose-sm max-w-none prose-headings:font-heading prose-headings:text-gold-light prose-strong:text-parchment prose-a:text-accent">
                            {!! $previewHtml !!}
                        </div>
                    @else
                        <div
                            class="relative h-full"
                            x-data="{
                                titulos: @js($todosTitulos),
                                aberto: false,
                                opcoes: [],
                                indiceAtivo: 0,
                                inicioMatch: 0,
                                fimMatch: 0,

                                atualizar() {
                                    const el = $refs.conteudoTextarea;
                                    const cursor = el.selectionStart;
                                    const antes = el.value.slice(0, cursor);
                                    const match = antes.match(/\[\[([^\[\]]*)$/);

                                    if (! match) { this.aberto = false; return; }

                                    const termo = match[1].toLowerCase();
                                    this.opcoes = this.titulos.filter(t => t.toLowerCase().includes(termo)).slice(0, 8);
                                    this.inicioMatch = cursor - match[0].length;
                                    this.fimMatch = cursor;
                                    this.indiceAtivo = 0;
                                    this.aberto = this.opcoes.length > 0;
                                },

                                escolher(titulo) {
                                    const el = $refs.conteudoTextarea;
                                    const novoValor = el.value.slice(0, this.inicioMatch) + '[[' + titulo + ']]' + el.value.slice(this.fimMatch);
                                    el.value = novoValor;
                                    $wire.set('conteudo', novoValor);
                                    this.aberto = false;
                                    const novoCursor = this.inicioMatch + titulo.length + 4;
                                    requestAnimationFrame(() => { el.focus(); el.setSelectionRange(novoCursor, novoCursor); this.destacar(); });
                                },

                                // ── destaque de [[links]] por trás do textarea ──────────────
                                // O textarea real fica com o texto invisível (só o cursor
                                // aparece); esse <div> por trás mostra o mesmo texto, mas com
                                // os [[...]] coloridos e clicáveis -- como o textarea tem
                                // pointer-events normal e o backdrop só reativa clique nos
                                // próprios links (pointer-events-auto neles), digitar/clicar
                                // pra editar continua funcionando normalmente em qualquer
                                // outro ponto do texto.
                                //
                                // Monta os elementos via DOM (createElement/textContent) em vez
                                // de concatenar uma string de HTML -- assim não precisa escapar
                                // nada na mão (title com aspas, & etc. não quebram nada) e evita
                                // colocar aspas dentro do x-data, que o navegador decodificaria
                                // antes do Alpine rodar o JS.
                                destacar() {
                                    const el = $refs.conteudoTextarea;
                                    const texto = el.value;
                                    const titulosLower = this.titulos.map(t => t.toLowerCase());
                                    const backdrop = $refs.destaqueBackdrop;

                                    backdrop.innerHTML = '';

                                    const regex = /\[\[([^\[\]]+)\]\]/g;
                                    let ultimoIndice = 0;
                                    let m;

                                    while ((m = regex.exec(texto)) !== null) {
                                        if (m.index > ultimoIndice) {
                                            backdrop.appendChild(document.createTextNode(texto.slice(ultimoIndice, m.index)));
                                        }

                                        const titulo = m[1].trim();
                                        const existe = titulosLower.includes(titulo.toLowerCase());
                                        const link = document.createElement('a');
                                        link.href = '#';
                                        link.dataset.wikilink = titulo;
                                        link.className = existe
                                            ? 'text-accent underline decoration-accent/40 underline-offset-2 hover:decoration-accent cursor-pointer pointer-events-auto'
                                            : 'text-ember/70 underline decoration-dashed decoration-ember/40 underline-offset-2 hover:decoration-ember cursor-pointer pointer-events-auto';
                                        link.textContent = m[0];
                                        backdrop.appendChild(link);

                                        ultimoIndice = regex.lastIndex;
                                    }

                                    if (ultimoIndice < texto.length) {
                                        backdrop.appendChild(document.createTextNode(texto.slice(ultimoIndice)));
                                    }

                                    backdrop.appendChild(document.createTextNode('\n'));
                                },
                            }"
                            x-init="destacar()"
                        >
                            <div
                                x-ref="destaqueBackdrop"
                                wire:key="backdrop-{{ $notaSelecionadaId }}"
                                aria-hidden="true"
                                @click="const a = $event.target.closest('a[data-wikilink]'); if (a) { $event.preventDefault(); $wire.call('selecionarPorTitulo', a.dataset.wikilink); }"
                                class="pointer-events-none absolute inset-0 z-10 h-full w-full overflow-auto whitespace-pre-wrap break-words font-mono text-[.9rem] leading-relaxed text-parchment/85"
                                style="padding: 0; margin: 0; border: 1px solid transparent; box-sizing: border-box;"
                            >{!! $destaqueInicialHtml !!}</div>

                            <textarea
                                x-ref="conteudoTextarea"
                                wire:model.blur="conteudo" rows="20"
                                @input="atualizar(); destacar()"
                                @scroll="$refs.destaqueBackdrop.scrollTop = $event.target.scrollTop; $refs.destaqueBackdrop.scrollLeft = $event.target.scrollLeft"
                                @keyup.escape="aberto = false"
                                @keydown.arrow-down="if (aberto) { $event.preventDefault(); indiceAtivo = Math.min(indiceAtivo + 1, opcoes.length - 1); }"
                                @keydown.arrow-up="if (aberto) { $event.preventDefault(); indiceAtivo = Math.max(indiceAtivo - 1, 0); }"
                                @keydown.enter="if (aberto) { $event.preventDefault(); escolher(opcoes[indiceAtivo]); }"
                                class="relative h-full w-full resize-none bg-transparent font-mono text-[.9rem] leading-relaxed text-transparent caret-parchment placeholder:text-parchment/20 focus:outline-none"
                                style="padding: 0; margin: 0; border: 1px solid transparent; box-sizing: border-box;"
                                placeholder="Escreva em Markdown... use [[Nome da Nota]] para linkar outra nota."></textarea>

                            <div x-show="aberto" x-cloak x-on:click.outside="aberto = false"
                                class="absolute left-0 top-0 z-20 w-64 overflow-hidden rounded border border-accent/30 bg-[#14141c] shadow-2xl">
                                <template x-for="(opcao, i) in opcoes" :key="opcao">
                                    <button type="button"
                                        @click="escolher(opcao)"
                                        @mouseenter="indiceAtivo = i"
                                        :class="i === indiceAtivo ? 'bg-accent/15 text-accent' : 'text-parchment/70'"
                                        class="block w-full truncate px-3 py-2 text-left text-[.85rem] transition-colors"
                                        x-text="opcao"
                                    ></button>
                                </template>
                            </div>
                        </div>
                    @endif
                </div>
            @else
                <div class="flex flex-1 flex-col items-center justify-center text-parchment/25">
                    <svg class="mb-3 h-10 w-10" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.3">
                        <path d="M6 4h14l6 6v18H6z"/><path d="M20 4v6h6"/>
                    </svg>
                    <p>Selecione uma nota ou crie uma nova.</p>
                </div>
            @endif
        </div>
    </div>

    @if ($confirmandoExclusaoId)
        <div wire:click.self="cancelarExclusao"
             class="fixed inset-0 z-[100] flex items-center justify-center bg-black/75 p-4">
            <div class="w-full max-w-sm rounded border border-accent/30 bg-[#14141c] p-7 shadow-2xl">
                <div class="mb-3 font-heading text-base text-gold-light">Excluir Nota</div>
                <p class="mb-6 text-[.95rem] leading-relaxed text-parchment/60">
                    Tem certeza que deseja excluir <strong class="text-parchment">{{ $confirmandoExclusaoTitulo }}</strong>?
                </p>
                <div class="flex justify-end gap-3">
                    <button wire:click="cancelarExclusao" class="rounded border border-white/15 px-4 py-2 font-heading text-[.66rem] uppercase tracking-wider text-parchment/50 hover:text-parchment">Cancelar</button>
                    <button wire:click="excluir" class="rounded border border-ember/50 bg-gradient-to-br from-ember-dark via-ember to-ember-dark px-4 py-2 font-heading text-[.66rem] uppercase tracking-wider text-parchment hover:brightness-110">Sim, excluir</button>
                </div>
            </div>
        </div>
    @endif
</div>
