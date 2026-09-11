@php
    $imagemFundoUrl = $layout->imagem_fundo ? \Illuminate\Support\Facades\Storage::url($layout->imagem_fundo) : null;
@endphp

<div
    x-data="{
        {{--
            ATENÇÃO -- todo este bloco (código JS e comentários) vive dentro
            de um atributo HTML delimitado por ASPAS DUPLAS. Nunca escreva "
            literal aqui dentro, nem em comentário, nem escapada com \" --
            o HTML não entende esse tipo de escape e fecha o atributo no
            meio, quebrando a página inteira. Use aspas simples ou ` sempre
            que precisar de string/citação aqui dentro. (Mesma regra do
            x-data de resources/views/livewire/mesa-virtual-board.blade.php,
            que é de onde a maior parte deste bloco veio, aparado -- sem
            token, chat, combate ou névoa de revelação, que não existem
            fora de uma sessão de verdade.)
        --}}
        zoom: 1,
        camX: 0,
        camY: 0,
        CELULA_PX: 64,

        viewportW: 600,
        viewportH: 600,

        arrastandoCamera: false,
        panInicio: { x: 0, y: 0, camX: 0, camY: 0 },

        desenhandoParede: false,
        paredeInicio: null,
        paredeFimAtual: null,

        celulasSelecionadas: [],
        ultimaCelulaSelecionada: null,
        nomeGrupoNovo: '',

        atualizarTamanhoViewport() {
            if (!this.$refs.viewport) return;
            const rect = this.$refs.viewport.getBoundingClientRect();
            this.viewportW = rect.width;
            this.viewportH = rect.height;
        },

        escalaAtual() {
            return Math.round(this.CELULA_PX * this.zoom);
        },

        ajustarZoom(delta) {
            this.zoom = Math.min(8, Math.max(0.2, +(this.zoom + delta).toFixed(2)));
        },

        resetCamera() {
            this.zoom = 1;
            this.camX = 0;
            this.camY = 0;
        },

        telaParaMundo(clientX, clientY) {
            const rect = this.$refs.viewport.getBoundingClientRect();
            const escala = this.escalaAtual();

            return {
                x: this.camX + (clientX - rect.left - rect.width / 2) / escala,
                y: this.camY + (clientY - rect.top - rect.height / 2) / escala,
            };
        },

        iniciarPanCamera(event) {
            event.preventDefault();
            this.arrastandoCamera = true;

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;

            this.panInicio = { x: clientX, y: clientY, camX: this.camX, camY: this.camY };
        },

        // ferramenta 'sala': clique-e-arraste marca célula por célula do
        // lado do cliente só -- vira um grupo quando o mestre der nome e
        // salvar (nunca toca o servidor antes disso).
        iniciarSelecao(event) {
            event.preventDefault();
            this.ultimaCelulaSelecionada = null;
            this.selecionarNaPosicao(event);
        },

        selecionarNaPosicao(event) {
            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const mundo = this.telaParaMundo(clientX, clientY);
            const celX = Math.floor(mundo.x);
            const celY = Math.floor(mundo.y);
            const chave = celX + '_' + celY;

            if (chave === this.ultimaCelulaSelecionada) return;
            this.ultimaCelulaSelecionada = chave;

            if (! this.celulasSelecionadas.some(c => c.x === celX && c.y === celY)) {
                this.celulasSelecionadas.push({ x: celX, y: celY });
            }
        },

        // ferramenta 'parede': clique-e-arraste desenha 1 segmento, com as
        // duas pontas encaixadas no canto da grade mais próximo.
        iniciarDesenhoParede(event) {
            event.preventDefault();
            this.desenhandoParede = true;

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const mundo = this.telaParaMundo(clientX, clientY);

            this.paredeInicio = { x: Math.round(mundo.x), y: Math.round(mundo.y) };
            this.paredeFimAtual = this.paredeInicio;
        },

        atualizarDesenhoParede(event) {
            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const mundo = this.telaParaMundo(clientX, clientY);

            this.paredeFimAtual = { x: Math.round(mundo.x), y: Math.round(mundo.y) };
        },

        finalizarDesenhoParede() {
            const inicio = this.paredeInicio;
            const fim = this.paredeFimAtual;
            this.desenhandoParede = false;
            this.paredeInicio = null;
            this.paredeFimAtual = null;

            if (!inicio || !fim) return;
            if (inicio.x === fim.x && inicio.y === fim.y) return;

            $wire.criarParede(inicio.x, inicio.y, fim.x, fim.y);
        },

        // roteia o mousedown/touchstart do tabuleiro conforme a ferramenta
        // atual -- só uma das três coisas por vez.
        iniciarAcao(event) {
            if ($wire.ferramenta === 'parede') return this.iniciarDesenhoParede(event);
            if ($wire.ferramenta === 'sala') return this.iniciarSelecao(event);

            return this.iniciarPanCamera(event);
        },

        mover(event) {
            if (this.desenhandoParede) {
                this.atualizarDesenhoParede(event);
                return;
            }

            if ($wire.ferramenta === 'sala') {
                // só acumula enquanto o botão está pressionado -- o
                // 'mousedown' inicial já chamou iniciarSelecao(), aqui só
                // continua se o navegador reportar o botão ainda apertado.
                if (event.buttons === 1 || (event.touches && event.touches.length)) {
                    this.selecionarNaPosicao(event);
                }
                return;
            }

            if (this.arrastandoCamera) {
                const clientX = event.touches ? event.touches[0].clientX : event.clientX;
                const clientY = event.touches ? event.touches[0].clientY : event.clientY;
                const escala = this.escalaAtual();
                this.camX = this.panInicio.camX - (clientX - this.panInicio.x) / escala;
                this.camY = this.panInicio.camY - (clientY - this.panInicio.y) / escala;
            }
        },

        soltar() {
            if (this.desenhandoParede) {
                this.finalizarDesenhoParede();
                return;
            }

            this.arrastandoCamera = false;
        },

        // pixel de tela pro ponto médio/pontas de uma parede.
        pontoTelaParede(x, y) {
            const escala = this.escalaAtual();

            return {
                x: this.viewportW / 2 + (x - this.camX) * escala,
                y: this.viewportH / 2 + (y - this.camY) * escala,
            };
        },

        estiloParede(x1, y1, x2, y2) {
            const ESPESSURA = 4;
            const p1 = this.pontoTelaParede(x1, y1);
            const p2 = this.pontoTelaParede(x2, y2);

            const dx = p2.x - p1.x;
            const dy = p2.y - p1.y;
            const comprimento = Math.sqrt(dx * dx + dy * dy);
            const angulo = Math.atan2(dy, dx) * (180 / Math.PI);

            return `left: ${p1.x}px; top: ${p1.y - ESPESSURA / 2}px; width: ${comprimento}px; height: ${ESPESSURA}px; transform: rotate(${angulo}deg);`;
        },

        estiloPontoParede(x1, y1, x2, y2) {
            const meio = this.pontoTelaParede((x1 + x2) / 2, (y1 + y2) / 2);

            return `left: ${meio.x}px; top: ${meio.y}px;`;
        },

        estiloCelula(celX, celY) {
            const escala = this.escalaAtual();
            const screenX = (celX + 0.5 - this.camX) * escala;
            const screenY = (celY + 0.5 - this.camY) * escala;

            return `left: calc(50% + ${screenX}px); top: calc(50% + ${screenY}px); width: ${escala + 1}px; height: ${escala + 1}px;`;
        },

        hexSvgDataUri() {
            if (this._hexSvgCache) return this._hexSvgCache;

            const cor = '#c9a84c';
            const svg = '<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'64\' height=\'110.851\' viewBox=\'0 0 64 110.851\'>'
                + `<polygon points='32,0 64,18.475 64,55.425 32,73.901 0,55.425 0,18.475' fill='none' stroke='${cor}' stroke-width='1.5' stroke-opacity='0.4'/>`
                + `<polygon points='0,55.425 32,73.901 32,110.851 0,129.326 -32,110.851 -32,73.901' fill='none' stroke='${cor}' stroke-width='1.5' stroke-opacity='0.4'/>`
                + `<polygon points='64,55.425 96,73.901 96,110.851 64,129.326 32,110.851 32,73.901' fill='none' stroke='${cor}' stroke-width='1.5' stroke-opacity='0.4'/>`
                + `<polygon points='0,-55.425 32,-36.95 32,0 0,18.475 -32,0 -32,-36.95' fill='none' stroke='${cor}' stroke-width='1.5' stroke-opacity='0.4'/>`
                + `<polygon points='64,-55.425 96,-36.95 96,0 64,18.475 32,0 32,-36.95' fill='none' stroke='${cor}' stroke-width='1.5' stroke-opacity='0.4'/>`
                + '</svg>';

            this._hexSvgCache = 'data:image/svg+xml,' + encodeURIComponent(svg);

            return this._hexSvgCache;
        },

        estiloFundo(gridTipo, imagemUrl) {
            const escala = this.escalaAtual();
            const offsetX = this.viewportW / 2 - this.camX * escala;
            const offsetY = this.viewportH / 2 - this.camY * escala;

            const camadas = [];
            const tamanhos = [];
            const posicoes = [];

            if (imagemUrl) {
                camadas.push(`url('${imagemUrl}')`);
                tamanhos.push(`${escala}px ${escala}px`);
                posicoes.push(`${offsetX}px ${offsetY}px`);
            }

            if (gridTipo === 'quadrado') {
                camadas.push(
                    'linear-gradient(rgba(201,168,76,.12) 1px, transparent 1px)',
                    'linear-gradient(90deg, rgba(201,168,76,.12) 1px, transparent 1px)'
                );
                tamanhos.push(`${escala}px ${escala}px`, `${escala}px ${escala}px`);
                posicoes.push(`${offsetX}px ${offsetY}px`, `${offsetX}px ${offsetY}px`);
            } else if (gridTipo === 'hexagonal') {
                const alturaTile = Math.round(escala * 1.1547005383792517);
                camadas.push(`url(&quot;${this.hexSvgDataUri()}&quot;)`);
                tamanhos.push(`${escala}px ${alturaTile}px`);
                posicoes.push(`${offsetX}px ${offsetY}px`);
            }

            let estilo = 'background-color: #0d0d14;';
            if (camadas.length) estilo += ` background-image: ${camadas.join(', ')};`;
            if (tamanhos.length) estilo += ` background-size: ${tamanhos.join(', ')};`;
            if (posicoes.length) estilo += ` background-position: ${posicoes.join(', ')};`;

            return estilo;
        },
    }"
    x-init="$nextTick(() => atualizarTamanhoViewport())"
    @mousemove.window="mover($event)"
    @mouseup.window="soltar()"
    @touchmove.window="mover($event)"
    @touchend.window="soltar()"
    @resize.window="atualizarTamanhoViewport()"
>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded border border-accent/20 bg-ink/60 p-4 backdrop-blur-sm">
        <div class="flex items-center gap-3">
            <a href="{{ route('mestre.layouts.index') }}" class="text-parchment/40 no-underline hover:text-parchment" title="Voltar pra Meus Layouts">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M10 3L5 8l5 5"/></svg>
            </a>
            <h1 class="font-heading text-xl text-parchment">{{ $layout->nome }}</h1>
            <span @class([
                'rounded-full border px-2.5 py-0.5 font-heading text-[.58rem] uppercase tracking-wider',
                'border-emerald-600/25 bg-emerald-600/10 text-emerald-300' => $layout->publico,
                'border-accent/20 bg-accent/[.06] text-accent/70' => ! $layout->publico,
            ])>
                {{ $layout->publico ? 'Comunidade' : 'Privado' }}
            </span>
        </div>

        <button type="button" wire:click="iniciarEdicaoDetalhes"
            class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
            Editar detalhes
        </button>
    </div>

    @if ($editandoDetalhes)
        <div class="mb-4 flex flex-col gap-3 rounded border border-accent/20 bg-ink/60 p-4 backdrop-blur-sm">
            <div>
                <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Nome</label>
                <input type="text" wire:model="nome" maxlength="100"
                    class="w-full max-w-md rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.9rem] text-parchment focus:border-accent/50 focus:outline-none">
                @error('nome') <p class="mt-1 text-[.72rem] text-ember">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Descrição</label>
                <textarea wire:model="descricao" maxlength="1000" rows="3"
                    class="w-full max-w-md resize-none rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.9rem] text-parchment focus:border-accent/50 focus:outline-none"></textarea>
                @error('descricao') <p class="mt-1 text-[.72rem] text-ember">{{ $message }}</p> @enderror
            </div>
            <label class="flex w-fit cursor-pointer items-center gap-3">
                <span class="relative">
                    <input type="checkbox" wire:model="publico" class="peer sr-only">
                    <span class="block h-6 w-11 rounded-full bg-white/10 transition-colors peer-checked:bg-accent/60"></span>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-5 peer-checked:bg-[rgb(var(--accent-fg))]"></span>
                </span>
                <span class="text-[.85rem] text-parchment/60">{{ $publico ? 'Comunidade — outros mestres podem carregar' : 'Privado — só você usa' }}</span>
            </label>
            <div class="flex items-center gap-2">
                <button type="button" wire:click="salvarDetalhes"
                    class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                    Salvar
                </button>
                <button type="button" wire:click="$set('editandoDetalhes', false)"
                    class="rounded border border-white/10 px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/40 transition-colors hover:text-parchment/70">
                    Cancelar
                </button>
            </div>
        </div>
    @endif

    <div class="mb-4 flex flex-wrap items-center gap-3 rounded border border-accent/20 bg-ink/60 p-4 backdrop-blur-sm">
        <div>
            <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Grade</label>
            <select wire:model.live="gridTipo" wire:change="salvarGridTipo"
                class="rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                <option value="sem_grid" class="bg-ink">Livre (sem grade)</option>
                <option value="quadrado" class="bg-ink">Quadrado</option>
                <option value="hexagonal" class="bg-ink">Hexagonal</option>
            </select>
        </div>

        <div class="flex items-center gap-1.5">
            <span class="mr-1 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Ferramenta</span>
            <button type="button" @click="celulasSelecionadas = []" wire:click="$set('ferramenta', 'mover')"
                class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors {{ $ferramenta === 'mover' ? 'border-accent/50 bg-accent/15 text-accent' : 'border-white/10 text-parchment/50 hover:border-white/20' }}">
                Mover câmera
            </button>
            <button type="button" @click="celulasSelecionadas = []" wire:click="$set('ferramenta', 'parede')"
                class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors {{ $ferramenta === 'parede' ? 'border-accent/50 bg-accent/15 text-accent' : 'border-white/10 text-parchment/50 hover:border-white/20' }}">
                Desenhar parede
            </button>
            <button type="button" @click="celulasSelecionadas = []" wire:click="$set('ferramenta', 'sala')"
                class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors {{ $ferramenta === 'sala' ? 'border-accent/50 bg-accent/15 text-accent' : 'border-white/10 text-parchment/50 hover:border-white/20' }}">
                Marcar sala
            </button>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <input type="file" wire:model="novaImagemFundo" accept="image/*"
                class="max-w-[220px] text-[.78rem] text-parchment/70 file:mr-2 file:rounded file:border file:border-accent/25 file:bg-white/[.04] file:px-2.5 file:py-1.5 file:text-parchment/70 file:text-[.72rem] file:uppercase">
            <button type="button" wire:click="salvarImagemFundo"
                wire:loading.attr="disabled" wire:target="novaImagemFundo,salvarImagemFundo"
                class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 disabled:opacity-50">
                Enviar fundo
            </button>
            @if ($layout->imagem_fundo)
                <button type="button" wire:click="removerImagemFundo" wire:confirm="Remover a imagem de fundo?"
                    class="rounded border border-ember/40 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                    Remover
                </button>
            @endif
            @error('novaImagemFundo') <span class="text-[.72rem] text-ember">{{ $message }}</span> @enderror
        </div>

        @if ($ferramenta === 'parede')
            <button type="button" wire:click="limparParedes" wire:confirm="Remover todas as paredes desse layout?"
                class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                Limpar paredes
            </button>
            <p class="w-full text-[.75rem] italic text-parchment/30">Clique e arraste no tabuleiro pra desenhar uma parede. Passe o mouse sobre uma existente e clique no × pra remover.</p>
        @elseif ($ferramenta === 'sala')
            <div class="flex w-full flex-wrap items-center gap-2" x-show="celulasSelecionadas.length > 0" x-cloak>
                <input type="text" x-model="nomeGrupoNovo" placeholder="Nome da sala (ex: Cozinha, Sala de Estar)"
                    class="min-w-[220px] flex-1 rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                <button type="button"
                    @click="if (nomeGrupoNovo.trim() === '') return; $wire.criarGrupo(nomeGrupoNovo, celulasSelecionadas.map(c => [c.x, c.y])).then(() => { celulasSelecionadas = []; nomeGrupoNovo = ''; })"
                    class="shrink-0 rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                    Salvar sala (<span x-text="celulasSelecionadas.length"></span> células)
                </button>
                <button type="button" @click="celulasSelecionadas = []"
                    class="shrink-0 rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/40 transition-colors hover:text-parchment/70">
                    Limpar seleção
                </button>
            </div>
            <p class="w-full text-[.75rem] italic text-parchment/30">Clique e arraste no tabuleiro pra marcar uma área -- dê um nome e salve pra virar uma sala reutilizável quando esse layout for carregado numa sessão.</p>
        @else
            <p class="w-full text-[.75rem] italic text-parchment/30">Arraste o fundo pra mover a câmera e use a roda do mouse (ou os botões) pra dar zoom. Sem limite de tamanho.</p>
        @endif

        @if ($grupos->isNotEmpty())
            <div class="w-full border-t border-white/10 pt-3">
                <span class="mb-2 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/40">Salas salvas</span>
                <div class="flex flex-col gap-1.5">
                    @foreach ($grupos as $grupo)
                        <div wire:key="grupo-{{ $grupo->id }}" class="flex flex-wrap items-center gap-2 rounded border border-white/10 bg-white/[.03] px-3 py-1.5">
                            <span class="flex-1 truncate text-[.82rem] text-parchment/80">{{ $grupo->nome }}</span>
                            <span class="text-[.7rem] text-parchment/30">{{ $grupo->celulas_count }} célula(s)</span>
                            <button type="button" wire:click="excluirGrupo({{ $grupo->id }})" wire:confirm="Excluir a sala &quot;{{ $grupo->nome }}&quot;?"
                                class="text-[.7rem] text-parchment/35 underline decoration-dotted hover:text-parchment/65">
                                excluir
                            </button>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <div class="mb-2 flex items-center justify-end gap-1.5">
        <button type="button" @click="ajustarZoom(-0.2)"
            class="flex h-7 w-7 items-center justify-center rounded border border-white/10 text-parchment/60 transition-colors hover:border-white/20 hover:text-parchment/90">
            −
        </button>
        <span class="min-w-[3.2rem] text-center font-heading text-[.65rem] uppercase tracking-wider text-parchment/40" x-text="Math.round(zoom * 100) + '%'"></span>
        <button type="button" @click="ajustarZoom(0.2)"
            class="flex h-7 w-7 items-center justify-center rounded border border-white/10 text-parchment/60 transition-colors hover:border-white/20 hover:text-parchment/90">
            +
        </button>
        <button type="button" @click="resetCamera()"
            class="ml-1 rounded border border-white/10 px-2.5 py-1 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
            Centralizar
        </button>
    </div>

    <div
        x-ref="viewport"
        @wheel.prevent="ajustarZoom($event.deltaY < 0 ? 0.15 : -0.15)"
        @mousedown="iniciarAcao($event)"
        @touchstart="iniciarAcao($event)"
        :style="estiloFundo('{{ $layout->grid_tipo }}', {!! $imagemFundoUrl ? "'" . addslashes($imagemFundoUrl) . "'" : 'null' !!})"
        class="relative aspect-square w-full max-w-3xl overflow-hidden rounded border border-accent/25 shadow-inner"
        :class="$wire.ferramenta === 'parede' ? 'cursor-crosshair' : ($wire.ferramenta === 'sala' ? 'cursor-cell' : 'cursor-grab active:cursor-grabbing')"
    >
        {{-- {{ }} (escapado) de propósito -- json_encode() gera aspas duplas
             literais, que quebrariam o atributo x-for="..." (também
             delimitado por aspas duplas). Mesmo cuidado do board de sessão. --}}
        <template x-for="parede in {{ json_encode($paredesJson) }}" :key="'parede-' + parede[0]">
            <div :style="estiloParede(parede[1], parede[2], parede[3], parede[4])"
                class="pointer-events-none absolute z-[3] origin-left rounded-full bg-gold"
            ></div>
        </template>

        @if ($ferramenta === 'parede')
            {{--
                Condicional do BLADE, não x-show do Alpine -- um x-show
                dentro de <template x-for> não escondia esse botão de
                verdade (mesmo bug encontrado e corrigido no board de
                sessão: a expressão avaliava false certinho, mas o
                "display:none" nunca chegava a ser aplicado no clone
                gerado pelo x-for). $ferramenta já dispara um re-render do
                Livewire a cada troca, então o @if sozinho já é reativo.
            --}}
            <template x-for="parede in {{ json_encode($paredesJson) }}" :key="'parede-del-' + parede[0]">
                <button type="button"
                    :style="estiloPontoParede(parede[1], parede[2], parede[3], parede[4])"
                    @click="$wire.removerParede(parede[0])"
                    class="absolute z-[4] flex h-5 w-5 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border border-ember/60 bg-ink text-ember transition-colors hover:bg-ember/20"
                >
                    <svg class="h-2.5 w-2.5" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 2l8 8M10 2l-8 8"/></svg>
                </button>
            </template>
        @endif

        <div x-show="desenhandoParede" x-cloak
            :style="estiloParede(paredeInicio?.x ?? 0, paredeInicio?.y ?? 0, paredeFimAtual?.x ?? 0, paredeFimAtual?.y ?? 0)"
            class="pointer-events-none absolute z-[3] origin-left rounded-full bg-gold/60"
        ></div>

        <template x-for="celula in celulasSelecionadas" :key="'sel-' + celula.x + '_' + celula.y">
            <div :style="estiloCelula(celula.x, celula.y)"
                class="pointer-events-none absolute z-[6] -translate-x-1/2 -translate-y-1/2 border-2 border-accent bg-accent/30"
            ></div>
        </template>

        @if (! $imagemFundoUrl && empty($paredesJson) && $grupos->isEmpty())
            <p class="pointer-events-none absolute inset-0 flex items-center justify-center px-8 text-center text-[.85rem] italic text-parchment/25">
                Envie um fundo, desenhe paredes ou marque salas pra começar a montar esse layout.
            </p>
        @endif
    </div>

    <p class="mt-3 text-[.78rem] italic text-parchment/25">
        Esse layout não tem jogadores nem tokens -- é só o mapa (fundo, grade, paredes e salas) que você vai poder carregar depois na mesa de qualquer sessão sua, clicando em "Carregar Layout".
    </p>
</div>
