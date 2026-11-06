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
            token, chat, combate, névoa ou fundo de imagem, que não fazem
            sentido pra um pedacinho de mapa solto.)
        --}}
        zoom: 1,
        camX: 0,
        camY: 0,
        CELULA_PX: 64,

        viewportW: 600,
        viewportH: 600,

        // Espelha a classe .alto-contraste do <html> numa propriedade
        // reativa do Alpine -- ver o mesmo comentário, bem mais longo, em
        // mesa-virtual-board.blade.php (é de lá que esse bloco inteiro
        // veio). Precisa disso porque o botão que liga/desliga fica na
        // sidebar, um componente Alpine diferente deste.
        altoContraste: false,

        arrastandoCamera: false,
        panInicio: { x: 0, y: 0, camX: 0, camY: 0 },

        desenhandoParede: false,
        paredeGridTipo: 'quadrado',
        paredeInicio: null,
        paredeFimAtual: null,

        // painel flutuante de grade -- só existe aqui no Alpine (não
        // precisa de autorização no servidor pra abrir/fechar, só a
        // ação de salvar dentro dele chama o Livewire).
        configEstruturaAberta: false,

        {{--
            `paredes` é dono só do Alpine a partir daqui -- semeado UMA VEZ
            com o que o servidor mandou nesse primeiro render, e dali em
            diante só mexido por push()/filter() client-side quando o
            próprio Alpine cria/apaga um segmento. ANTES, o <template x-for>
            lia direto `{{ json_encode($paredesJson) }}` toda vez -- um
            literal novo a cada morph do Livewire, e o Livewire não tem como
            saber que os <div>/<button> soltos depois do </template> são
            clones que o Alpine injetou (não existem no HTML que o servidor
            manda, só no DOM vivo) -- o morph ora deixava um clone órfão pra
            trás, travado no tamanho/posição de quando foi criado (mesmo bug
            "última parede desenhada fica presa na tela" corrigido em
            LayoutEditor, ver docs/decisoes-estruturais.md). Com `paredes`
            vivendo só no Alpine, o x-for nunca muda de expressão (sempre
            "parede in paredes"), então não tem nada pro morph bagunçar ali.
        --}}
        paredes: {{ json_encode($paredesJson) }},

        atualizarTamanhoViewport() {
            if (!this.$refs.viewport) return;
            const rect = this.$refs.viewport.getBoundingClientRect();
            this.viewportW = rect.width;
            this.viewportH = rect.height;
        },

        escalaAtual() {
            return Math.round(this.CELULA_PX * this.zoom);
        },

        {{--
            Agrupado num requestAnimationFrame por quadro, não aplicado
            direto a cada chamada -- mesmo motivo de MesaVirtualBoard::
            ajustarZoom() (não repetido aqui): rolar rápido demais chama
            isso mais vezes do que o navegador consegue repintar a grade
            hexagonal (que precisa REESCALAR o SVG de fundo a cada
            mudança), deixando a grade visivelmente "atrasada" por um
            instante.
        --}}
        ajustarZoom(delta) {
            this._zoomDeltaPendente = (this._zoomDeltaPendente || 0) + delta;
            if (this._zoomRafPendente) return;

            this._zoomRafPendente = true;
            requestAnimationFrame(() => {
                this.zoom = Math.min(8, Math.max(0.2, +(this.zoom + this._zoomDeltaPendente).toFixed(2)));
                this._zoomDeltaPendente = 0;
                this._zoomRafPendente = false;
            });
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

        // Índice (col, row) da célula hexagonal que contém (x, y) -- mesma
        // matemática de App\Models\MesaVirtual::celulaHexagonal(), só que
        // devolve o ÍNDICE inteiro, não o centro (ver mesa-virtual-board
        // pra mais detalhe, este bloco foi portado de lá).
        celulaHexIndice(x, y) {
            const ESPACAMENTO = 0.8660254037844386;
            const row = Math.round(y / ESPACAMENTO - 0.5);
            const offset = (row % 2 !== 0) ? 0.5 : 0;
            const col = Math.round(x - offset - 0.5);

            return { x: col, y: row };
        },

        hexIndiceParaMundo(col, row) {
            const ESPACAMENTO = 0.8660254037844386;
            const ALTURA = 1.1547005383792517;
            const offset = (row % 2 !== 0) ? 0.5 : 0;

            return { x: col + 0.5 + offset, y: row * ESPACAMENTO + (ALTURA / 2) };
        },

        // Vértice do hexágono (dos 6 da célula que contém o ponto) mais
        // próximo de (x, y) -- pra encaixar ponta de parede na quina do
        // hexágono, equivalente ao Math.round() de quadrado (que encaixa
        // no CANTO da célula).
        verticeHexMaisProximo(x, y) {
            const ALTURA = 1.1547005383792517;
            const indice = this.celulaHexIndice(x, y);
            const centro = this.hexIndiceParaMundo(indice.x, indice.y);

            const vertices = [
                { x: centro.x, y: centro.y - ALTURA / 2 },
                { x: centro.x + 0.5, y: centro.y - ALTURA / 4 },
                { x: centro.x + 0.5, y: centro.y + ALTURA / 4 },
                { x: centro.x, y: centro.y + ALTURA / 2 },
                { x: centro.x - 0.5, y: centro.y + ALTURA / 4 },
                { x: centro.x - 0.5, y: centro.y - ALTURA / 4 },
            ];

            let melhor = vertices[0];
            let menorDist = Infinity;
            for (const vertice of vertices) {
                const dist = (vertice.x - x) ** 2 + (vertice.y - y) ** 2;
                if (dist < menorDist) {
                    menorDist = dist;
                    melhor = vertice;
                }
            }

            return melhor;
        },

        // Ponto de encaixe genérico pra ponta de parede -- canto da célula
        // em grade quadrada, vértice do hexágono em grade hexagonal.
        pontoParedeGenerico(x, y, gridTipo) {
            if (gridTipo === 'hexagonal') return this.verticeHexMaisProximo(x, y);

            return { x: Math.round(x), y: Math.round(y) };
        },

        // parede/porta/janela: clique-e-arraste desenha 1 segmento,
        // encaixando as duas pontas no ponto da grade mais próximo.
        iniciarDesenhoParede(event, gridTipo) {
            event.preventDefault();
            this.desenhandoParede = true;
            this.paredeGridTipo = gridTipo;

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const mundo = this.telaParaMundo(clientX, clientY);

            this.paredeInicio = this.pontoParedeGenerico(mundo.x, mundo.y, gridTipo);
            this.paredeFimAtual = this.paredeInicio;
        },

        atualizarDesenhoParede(event) {
            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const mundo = this.telaParaMundo(clientX, clientY);

            this.paredeFimAtual = this.pontoParedeGenerico(mundo.x, mundo.y, this.paredeGridTipo);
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
        // atual.
        iniciarAcao(event) {
            if ($wire.ferramenta === 'parede') return this.iniciarDesenhoParede(event, '{{ $estrutura->grid_tipo }}');

            return this.iniciarPanCamera(event);
        },

        mover(event) {
            if (this.desenhandoParede) {
                this.atualizarDesenhoParede(event);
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

        hexSvgDataUri() {
            // Alto contraste (ver resources/css/app.css) precisa de um SVG
            // DIFERENTE -- linha mais grossa e 100% opaca em vez de 40%.
            // Cacheia por variante (normal vs alto contraste), não só uma
            // vez, porque o modo liga/desliga em runtime sem recarregar a
            // página (ver resources/js/alto-contraste.js).
            const altoContraste = this.altoContraste;
            if (this._hexSvgCache && this._hexSvgCacheAC === altoContraste) return this._hexSvgCache;

            const cor = altoContraste ? '#fff3c4' : '#c9a84c';
            const espessura = altoContraste ? '2.5' : '1.5';
            const opacidade = altoContraste ? '1' : '0.4';
            const svg = '<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'64\' height=\'110.851\' viewBox=\'0 0 64 110.851\'>'
                + `<polygon points='32,0 64,18.475 64,55.425 32,73.901 0,55.425 0,18.475' fill='none' stroke='${cor}' stroke-width='${espessura}' stroke-opacity='${opacidade}'/>`
                + `<polygon points='0,55.425 32,73.901 32,110.851 0,129.326 -32,110.851 -32,73.901' fill='none' stroke='${cor}' stroke-width='${espessura}' stroke-opacity='${opacidade}'/>`
                + `<polygon points='64,55.425 96,73.901 96,110.851 64,129.326 32,110.851 32,73.901' fill='none' stroke='${cor}' stroke-width='${espessura}' stroke-opacity='${opacidade}'/>`
                + `<polygon points='0,-55.425 32,-36.95 32,0 0,18.475 -32,0 -32,-36.95' fill='none' stroke='${cor}' stroke-width='${espessura}' stroke-opacity='${opacidade}'/>`
                + `<polygon points='64,-55.425 96,-36.95 96,0 64,18.475 32,0 32,-36.95' fill='none' stroke='${cor}' stroke-width='${espessura}' stroke-opacity='${opacidade}'/>`
                + '</svg>';

            this._hexSvgCache = 'data:image/svg+xml,' + encodeURIComponent(svg);
            this._hexSvgCacheAC = altoContraste;

            return this._hexSvgCache;
        },

        estiloFundo(gridTipo) {
            const escala = this.escalaAtual();
            const offsetX = this.viewportW / 2 - this.camX * escala;
            const offsetY = this.viewportH / 2 - this.camY * escala;

            const camadas = [];
            const tamanhos = [];
            const posicoes = [];

            if (gridTipo === 'quadrado') {
                const corLinha = this.altoContraste
                    ? 'rgba(255,243,196,.95)'
                    : 'rgba(201,168,76,.12)';
                camadas.push(
                    `linear-gradient(${corLinha} 1px, transparent 1px)`,
                    `linear-gradient(90deg, ${corLinha} 1px, transparent 1px)`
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
    x-init="altoContraste = document.documentElement.classList.contains('alto-contraste'); $nextTick(() => atualizarTamanhoViewport())"
    @alto-contraste-mudou.window="altoContraste = $event.detail.ativo"
    @mousemove.window="mover($event)"
    @mouseup.window="soltar()"
    @touchmove.window="mover($event)"
    @touchend.window="soltar()"
    @resize.window="atualizarTamanhoViewport()"
>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded border border-accent/20 bg-ink/60 p-4 backdrop-blur-sm">
        <div class="flex items-center gap-3">
            <a href="{{ route('mestre.estruturas.index') }}" class="text-parchment/40 no-underline hover:text-parchment" title="Voltar pra Minhas Estruturas">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M10 3L5 8l5 5"/></svg>
            </a>
            <h1 class="font-heading text-xl text-parchment">{{ $estrutura->nome }}</h1>
            <span @class([
                'rounded-full border px-2.5 py-0.5 font-heading text-[.58rem] uppercase tracking-wider',
                'border-emerald-600/25 bg-emerald-600/10 text-emerald-300' => $estrutura->publico,
                'border-accent/20 bg-accent/[.06] text-accent/70' => ! $estrutura->publico,
            ])>
                {{ $estrutura->publico ? 'Comunidade' : 'Privado' }}
            </span>
        </div>

        <button type="button" wire:click="iniciarEdicaoDetalhes" @click="configEstruturaAberta = false"
            class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
            Editar detalhes
        </button>
    </div>

    <div class="relative flex flex-row items-start gap-3">
        <div class="flex shrink-0 flex-col gap-1.5 rounded border border-accent/20 bg-ink/60 p-1.5 backdrop-blur-sm">
            <button type="button" @click="configEstruturaAberta = !configEstruturaAberta" wire:click="$set('editandoDetalhes', false)"
                title="Configurações"
                :class="configEstruturaAberta ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80'"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                    <path d="M2 4h12M2 8h12M2 12h12"/>
                    <circle cx="9" cy="4" r="1.3" fill="currentColor" stroke="none"/>
                    <circle cx="5" cy="8" r="1.3" fill="currentColor" stroke="none"/>
                    <circle cx="11" cy="12" r="1.3" fill="currentColor" stroke="none"/>
                </svg>
            </button>

            <div class="my-0.5 border-t border-white/10"></div>

            <button type="button" @click="configEstruturaAberta = false" wire:click="$set('ferramenta', 'mover'); $set('editandoDetalhes', false)"
                title="Mover câmera"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $ferramenta === 'mover' ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                    <path d="M8 1v14M1 8h14"/>
                    <path d="M8 1L6.3 2.8M8 1l1.7 1.8M8 15l-1.7-1.8M8 15l1.7-1.8M1 8l1.8-1.7M1 8l1.8 1.7M15 8l-1.8-1.7M15 8l-1.8 1.7"/>
                </svg>
            </button>

            <button type="button" @click="configEstruturaAberta = false" wire:click="$set('ferramenta', 'parede'); $set('editandoDetalhes', false)"
                title="Parede"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $ferramenta === 'parede' ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
                    <rect x="2" y="6" width="5" height="8" rx=".5"/><rect x="9" y="2" width="5" height="12" rx=".5"/>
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
                    <span class="text-[.85rem] text-parchment/60">{{ $publico ? 'Comunidade — outros mestres podem carimbar' : 'Privado — só você usa' }}</span>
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

        <div x-show="configEstruturaAberta" x-cloak
            class="absolute left-[62px] top-0 z-30 w-80 max-w-[calc(100vw-5rem)] max-h-full overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl flex flex-col gap-3">
            <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Configurações da estrutura</span>

            <div>
                <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Grade</label>
                <select wire:model.live="gridTipo" wire:change="salvarGridTipo"
                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                    <option value="sem_grid" class="bg-ink">Livre (sem grade)</option>
                    <option value="quadrado" class="bg-ink">Quadrado</option>
                    <option value="hexagonal" class="bg-ink">Hexagonal</option>
                </select>
            </div>
        </div>

        @if ($ferramenta === 'parede' && ! $editandoDetalhes)
            <div x-show="! configEstruturaAberta" x-cloak
                class="absolute left-[62px] top-0 z-30 w-80 max-w-[calc(100vw-5rem)] max-h-full overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl flex flex-col gap-3">
                <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Parede</span>

                <div class="flex items-center gap-1.5">
                    <button type="button" wire:click="selecionarTipoDeParede('normal')"
                        class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors {{ ! $desenhandoComoPorta && ! $desenhandoComoJanela ? 'border-accent/50 bg-accent/15 text-accent' : 'border-white/10 text-parchment/50 hover:border-white/20' }}">
                        Parede
                    </button>
                    <button type="button" wire:click="selecionarTipoDeParede('porta')"
                        class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors {{ $desenhandoComoPorta ? 'border-ember/50 bg-ember/15 text-ember' : 'border-white/10 text-parchment/50 hover:border-white/20' }}">
                        Porta
                    </button>
                    <button type="button" wire:click="selecionarTipoDeParede('janela')"
                        class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors {{ $desenhandoComoJanela ? 'border-lore/50 bg-lore/15 text-lore' : 'border-white/10 text-parchment/50 hover:border-white/20' }}">
                        Janela
                    </button>
                </div>

                <button type="button"
                    @click="if (! confirm('Remover todos os segmentos dessa estrutura?')) return; $wire.limparParedes().then(() => { paredes = [] })"
                    class="w-fit rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                    Limpar tudo
                </button>
                <p class="text-[.75rem] italic text-parchment/30">Clique e arraste no tabuleiro pra desenhar um segmento -- as pontas encaixam no canto da grade mais próximo. Passe o mouse sobre um segmento existente e clique no × pra remover.</p>
            </div>
        @endif

        <div class="min-w-0 flex-1">
            <div
                x-ref="viewport"
                @wheel.prevent="ajustarZoom($event.deltaY < 0 ? 0.15 : -0.15)"
                @mousedown="iniciarAcao($event)"
                @touchstart="iniciarAcao($event)"
                :style="estiloFundo('{{ $estrutura->grid_tipo }}')"
                class="relative aspect-square w-full max-w-3xl overflow-hidden rounded border border-accent/25 shadow-inner"
                :class="$wire.ferramenta === 'parede' ? 'cursor-crosshair' : 'cursor-grab active:cursor-grabbing'"
            >
                <template x-for="parede in paredes" :key="'parede-' + parede.id">
                    <div :style="estiloParede(parede.x1, parede.y1, parede.x2, parede.y2)"
                        class="pointer-events-none absolute z-[3] origin-left rounded-full"
                        :class="parede.ehJanela
                            ? 'border-2 border-dashed border-lore bg-lore/30'
                            : (!parede.ehPorta ? 'bg-gold' : 'bg-ember')"
                    ></div>
                </template>

                @if ($ferramenta === 'parede')
                    {{--
                        Condicional do BLADE, não x-show do Alpine -- um x-show
                        dentro de <template x-for> não escondia esse botão de
                        verdade (mesmo bug encontrado e corrigido no board de
                        sessão). $ferramenta já dispara um re-render do Livewire a
                        cada troca, então o @if sozinho já é reativo o bastante.
                    --}}
                    <template x-for="parede in paredes" :key="'parede-del-' + parede.id">
                        <button type="button"
                            :style="estiloPontoParede(parede.x1, parede.y1, parede.x2, parede.y2)"
                            @click="$wire.removerParede(parede.id).then(() => { paredes = paredes.filter(p => p.id !== parede.id) })"
                            class="absolute z-[4] flex h-5 w-5 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border border-ember/60 bg-ink text-ember transition-colors hover:bg-ember/20"
                        >
                            <svg class="h-2.5 w-2.5" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 2l8 8M10 2l-8 8"/></svg>
                        </button>
                    </template>
                @endif

                {{-- prévia do segmento sendo desenhado agora -- muda de cor
                     conforme o tipo escolhido, mesmo truque já usado em
                     MesaVirtualBoard pra parede/porta/janela. --}}
                <div x-show="desenhandoParede" x-cloak
                    :style="estiloParede(paredeInicio?.x ?? 0, paredeInicio?.y ?? 0, paredeFimAtual?.x ?? 0, paredeFimAtual?.y ?? 0)"
                    class="pointer-events-none absolute z-[3] origin-left rounded-full"
                    :class="$wire.desenhandoComoJanela ? 'bg-lore/60' : ($wire.desenhandoComoPorta ? 'bg-ember/60' : 'bg-gold/60')"
                ></div>

                @if (empty($paredesJson))
                    <p class="pointer-events-none absolute inset-0 flex items-center justify-center px-8 text-center text-[.85rem] italic text-parchment/25">
                        Desenhe paredes, portas ou janelas pra começar a montar essa estrutura.
                    </p>
                @endif
            </div>

            <p class="mt-3 text-[.78rem] italic text-parchment/25">
                Essa estrutura não tem fundo nem salas de névoa -- é só o punhado de segmentos que você vai poder carimbar depois num ponto qualquer da mesa de qualquer sessão sua, clicando em "Estruturas".
            </p>
        </div>
    </div>
</div>
