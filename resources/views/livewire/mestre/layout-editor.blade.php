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

        {{--
            `paredes` é dono só do Alpine a partir daqui -- semeado UMA VEZ
            com o que o servidor mandou nesse primeiro render, e dali em
            diante só mexido por push()/filter() client-side quando o
            próprio Alpine cria/apaga uma parede. ANTES, o <template x-for>
            lia direto `{{ json_encode($paredesJson) }}` toda vez -- um
            literal novo a cada morph do Livewire. O Livewire não tem como
            saber que aqueles <div> soltos depois do </template> são clones
            que o Alpine injetou (não existem no HTML que o servidor manda,
            só no DOM vivo), então o morph ora deixava um clone órfão pra
            trás -- sem o `parede` do escopo do x-for, e por isso travado no
            tamanho/posição de quando foi criado (o bug "última parede
            desenhada fica presa na tela" que o usuário reportou -- nem
            envolver num <div> fixo resolveu, o Livewire ainda tentava
            casar o <template> com os clones). Com `paredes` vivendo só no
            Alpine, o x-for nunca muda de expressão (sempre "parede in
            paredes"), então não tem nada pro morph comparar/bagunçar ali.
            Ver docs/decisoes-estruturais.md.
        --}}
        paredes: {{ json_encode($paredesJson) }},

        celulasSelecionadas: [],
        ultimaCelulaSelecionada: null,
        nomeGrupoNovo: '',

        // painel flutuante de grade/fundo -- só existe aqui no Alpine
        // (não precisa de autorização no servidor pra abrir/fechar, só
        // as ações de salvar dentro dele chamam o Livewire).
        configMapaAberta: false,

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

            $wire.criarParede(inicio.x, inicio.y, fim.x, fim.y).then(novaParede => {
                if (novaParede) this.paredes.push(novaParede);
            });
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

        <button type="button" wire:click="iniciarEdicaoDetalhes" @click="configMapaAberta = false"
            class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
            Editar detalhes
        </button>
    </div>

    <div class="relative flex flex-row items-start gap-3">
        <div class="flex shrink-0 flex-col gap-1.5 rounded border border-accent/20 bg-ink/60 p-1.5 backdrop-blur-sm">
            <button type="button" @click="configMapaAberta = !configMapaAberta" wire:click="$set('editandoDetalhes', false)"
                title="Configurações"
                :class="configMapaAberta ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80'"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                    <path d="M2 4h12M2 8h12M2 12h12"/>
                    <circle cx="9" cy="4" r="1.3" fill="currentColor" stroke="none"/>
                    <circle cx="5" cy="8" r="1.3" fill="currentColor" stroke="none"/>
                    <circle cx="11" cy="12" r="1.3" fill="currentColor" stroke="none"/>
                </svg>
            </button>

            <div class="my-0.5 border-t border-white/10"></div>

            <button type="button" @click="celulasSelecionadas = []; configMapaAberta = false" wire:click="$set('ferramenta', 'mover'); $set('editandoDetalhes', false)"
                title="Mover câmera"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $ferramenta === 'mover' ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                    <path d="M8 1v14M1 8h14"/>
                    <path d="M8 1L6.3 2.8M8 1l1.7 1.8M8 15l-1.7-1.8M8 15l1.7-1.8M1 8l1.8-1.7M1 8l1.8 1.7M15 8l-1.8-1.7M15 8l-1.8 1.7"/>
                </svg>
            </button>

            <button type="button" @click="celulasSelecionadas = []; configMapaAberta = false" wire:click="$set('ferramenta', 'parede'); $set('editandoDetalhes', false)"
                title="Parede"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $ferramenta === 'parede' ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
                    <rect x="2" y="6" width="5" height="8" rx=".5"/><rect x="9" y="2" width="5" height="12" rx=".5"/>
                </svg>
            </button>

            <button type="button" @click="configMapaAberta = false" wire:click="$set('ferramenta', 'sala'); $set('editandoDetalhes', false)"
                title="Sala"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $ferramenta === 'sala' ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                    <rect x="2" y="2" width="12" height="12" rx="1" stroke-dasharray="2.3 2"/>
                </svg>
            </button>

            <div class="my-0.5 border-t border-white/10"></div>

            <button type="button" @click="ajustarZoom(-0.2)" title="Diminuir zoom"
                class="flex h-9 w-9 items-center justify-center rounded border border-white/10 text-parchment/60 transition-colors hover:border-white/20 hover:text-parchment/90">
                −
            </button>

            <span class="text-center font-heading text-[.58rem] uppercase tracking-wider text-parchment/40" x-text="Math.round(zoom * 100) + '%'"></span>

            <button type="button" @click="ajustarZoom(0.2)" title="Aumentar zoom"
                class="flex h-9 w-9 items-center justify-center rounded border border-white/10 text-parchment/60 transition-colors hover:border-white/20 hover:text-parchment/90">
                +
            </button>

            <button type="button" @click="resetCamera()" title="Centralizar câmera"
                class="flex h-9 w-9 items-center justify-center rounded border border-white/10 text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                    <circle cx="8" cy="8" r="5.5"/>
                    <path d="M8 1v2.5M8 12.5V15M1 8h2.5M12.5 8H15"/>
                </svg>
            </button>
        </div>

        @if ($editandoDetalhes)
            <div class="absolute left-[62px] top-0 z-30 w-80 max-w-[calc(100vw-5rem)] max-h-full overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl flex flex-col gap-3">
                <div>
                    <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Nome</label>
                    <input type="text" wire:model="nome" maxlength="100"
                        class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.9rem] text-parchment focus:border-accent/50 focus:outline-none">
                    @error('nome') <p class="mt-1 text-[.72rem] text-ember">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Descrição</label>
                    <textarea wire:model="descricao" maxlength="1000" rows="3"
                        class="w-full resize-none rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.9rem] text-parchment focus:border-accent/50 focus:outline-none"></textarea>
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

        <div x-show="configMapaAberta" x-cloak
            class="absolute left-[62px] top-0 z-30 w-80 max-w-[calc(100vw-5rem)] max-h-full overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl flex flex-col gap-3">
            <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Configurações do mapa</span>

            <div>
                <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Grade</label>
                <select wire:model.live="gridTipo" wire:change="salvarGridTipo"
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                    <option value="sem_grid" class="bg-ink">Livre (sem grade)</option>
                    <option value="quadrado" class="bg-ink">Quadrado</option>
                    <option value="hexagonal" class="bg-ink">Hexagonal</option>
                </select>
            </div>

            <div class="flex flex-col gap-2">
                <label class="block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Imagem de fundo</label>
                <input type="file" wire:model="novaImagemFundo" accept="image/*"
                    class="w-full text-[.78rem] text-parchment/70 file:mr-2 file:rounded file:border file:border-accent/25 file:bg-white/[.04] file:px-2.5 file:py-1.5 file:text-parchment/70 file:text-[.72rem] file:uppercase">
                <div class="flex items-center gap-2">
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
                </div>
                @error('novaImagemFundo') <span class="text-[.72rem] text-ember">{{ $message }}</span> @enderror
            </div>
        </div>

        @if ($ferramenta === 'parede' && ! $editandoDetalhes)
            <div x-show="! configMapaAberta" x-cloak
                class="absolute left-[62px] top-0 z-30 w-80 max-w-[calc(100vw-5rem)] max-h-full overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl flex flex-col gap-3">
                <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Parede</span>
                <button type="button"
                    @click="if (! confirm('Remover todas as paredes desse layout?')) return; $wire.limparParedes().then(() => { paredes = [] })"
                    class="w-fit rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                    Limpar paredes
                </button>
                <p class="text-[.75rem] italic text-parchment/30">Clique e arraste no tabuleiro pra desenhar uma parede. Passe o mouse sobre uma existente e clique no × pra remover.</p>
            </div>
        @endif

        @if ($ferramenta === 'sala' && ! $editandoDetalhes)
            <div x-show="! configMapaAberta" x-cloak
                class="absolute left-[62px] top-0 z-30 w-80 max-w-[calc(100vw-5rem)] max-h-full overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl flex flex-col gap-3">
                <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Sala</span>

                <div x-show="celulasSelecionadas.length > 0" x-cloak class="flex flex-col gap-2">
                    <input type="text" x-model="nomeGrupoNovo" placeholder="Nome da sala (ex: Cozinha, Sala de Estar)"
                        class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                    <div class="flex items-center gap-2">
                        <button type="button"
                            @click="if (nomeGrupoNovo.trim() === '') return; $wire.criarGrupo(nomeGrupoNovo, celulasSelecionadas.map(c => [c.x, c.y])).then(() => { celulasSelecionadas = []; nomeGrupoNovo = ''; })"
                            class="shrink-0 rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                            Salvar (<span x-text="celulasSelecionadas.length"></span>)
                        </button>
                        <button type="button" @click="celulasSelecionadas = []"
                            class="shrink-0 rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/40 transition-colors hover:text-parchment/70">
                            Limpar seleção
                        </button>
                    </div>
                </div>
                <p class="text-[.75rem] italic text-parchment/30">Clique e arraste no tabuleiro pra marcar uma área -- dê um nome e salve pra virar uma sala reutilizável quando esse layout for carregado numa sessão.</p>

                @if ($grupos->isNotEmpty())
                    <div class="border-t border-white/10 pt-3">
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
        @endif

        <div class="min-w-0 flex-1">
            <div
                x-ref="viewport"
                @wheel.prevent="ajustarZoom($event.deltaY < 0 ? 0.15 : -0.15)"
                @mousedown="iniciarAcao($event)"
                @touchstart="iniciarAcao($event)"
                :style="estiloFundo('{{ $layout->grid_tipo }}', {!! $imagemFundoUrl ? "'" . addslashes($imagemFundoUrl) . "'" : 'null' !!})"
                class="relative aspect-square w-full max-w-3xl overflow-hidden rounded border border-accent/25 shadow-inner"
                :class="$wire.ferramenta === 'parede' ? 'cursor-crosshair' : ($wire.ferramenta === 'sala' ? 'cursor-cell' : 'cursor-grab active:cursor-grabbing')"
            >
                <template x-for="parede in paredes" :key="'parede-' + parede[0]">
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
                    <template x-for="parede in paredes" :key="'parede-del-' + parede[0]">
                        <button type="button"
                            :style="estiloPontoParede(parede[1], parede[2], parede[3], parede[4])"
                            @click="$wire.removerParede(parede[0]).then(() => { paredes = paredes.filter(p => p[0] !== parede[0]) })"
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
    </div>
</div>
