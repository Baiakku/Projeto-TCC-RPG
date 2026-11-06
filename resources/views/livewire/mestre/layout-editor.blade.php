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

        // Espelha a classe .alto-contraste do <html> numa propriedade
        // reativa do Alpine -- ver o mesmo comentário, bem mais longo, em
        // mesa-virtual-board.blade.php (é de lá que esse bloco inteiro
        // veio). Precisa disso porque o botão que liga/desliga fica na
        // sidebar, um componente Alpine diferente deste.
        altoContraste: false,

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

        // imagem de fundo (mapa) -- mesmo mecanismo de
        // MesaVirtualBoard::estiloImagemFundo() (ver comentário grande
        // lá, não repetido aqui): largura/altura/offset em unidade de
        // MUNDO (célula, não pixel); as versões Salva são a cópia do que
        // já está gravado, pra Cancelar voltar exatamente pro que já
        // estava.
        //
        // Começam em valores NEUTROS fixos aqui -- NUNCA em algo lido de
        // config_json direto no texto deste x-data (ver
        // carregarConfigFundoInicial() mais abaixo pro valor de verdade e
        // o comentário grande equivalente em MesaVirtualBoard::
        // estiloImagemFundo() pro motivo completo): config_json muda
        // sempre que o mestre salva um ajuste, inclusive no PRIMEIRO
        // envio de imagem -- se esse número aparecesse aqui, o TEXTO
        // deste atributo x-data mudaria nesse morph, e isso quebrava
        // @mousedown do viewport inteiro depois (câmera, arrastar
        // imagem, redimensionar -- tudo, sem erro nenhum no console).
        fundoLargura: 10,
        fundoAltura: 10,
        fundoOffsetX: 0,
        fundoOffsetY: 0,
        fundoLarguraSalva: 10,
        fundoAlturaSalva: 10,
        fundoOffsetXSalva: 0,
        fundoOffsetYSalva: 0,
        ajustandoFundo: false,
        arrastandoFundo: false,
        fundoPanInicio: { x: 0, y: 0, offsetX: 0, offsetY: 0 },
        redimensionandoFundo: null,
        fundoResizeInicio: { x: 0, y: 0, largura: 0, altura: 0, offsetX: 0, offsetY: 0 },

        carregarConfigFundoInicial() {
            if (!this.$refs.viewport) return;

            const bruto = this.$refs.viewport.dataset.fundoConfig;
            if (!bruto) return;

            const cfg = JSON.parse(bruto);
            if (!cfg) return;

            this.fundoLargura = this.fundoLarguraSalva = cfg.largura;
            this.fundoAltura = this.fundoAlturaSalva = cfg.altura;
            this.fundoOffsetX = this.fundoOffsetXSalva = cfg.offsetX;
            this.fundoOffsetY = this.fundoOffsetYSalva = cfg.offsetY;
        },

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
            instante -- o "zoom quebra o padrão" que o usuário reportou.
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
            if (this.ajustandoFundo) return this.iniciarArrasteFundo(event);
            if ($wire.ferramenta === 'parede') return this.iniciarDesenhoParede(event);
            if ($wire.ferramenta === 'sala') return this.iniciarSelecao(event);

            return this.iniciarPanCamera(event);
        },

        mover(event) {
            if (this.redimensionandoFundo) {
                this.atualizarRedimensionarFundo(event);
                return;
            }

            if (this.arrastandoFundo) {
                const clientX = event.touches ? event.touches[0].clientX : event.clientX;
                const clientY = event.touches ? event.touches[0].clientY : event.clientY;
                const escala = this.escalaAtual();
                this.fundoOffsetX = this.fundoPanInicio.offsetX + (clientX - this.fundoPanInicio.x) / escala;
                this.fundoOffsetY = this.fundoPanInicio.offsetY + (clientY - this.fundoPanInicio.y) / escala;
                return;
            }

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
            if (this.redimensionandoFundo) {
                this.redimensionandoFundo = null;
                return;
            }

            if (this.arrastandoFundo) {
                this.arrastandoFundo = false;
                return;
            }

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

        // Grade (linhas da célula) -- OVERLAY PRÓPRIO, separado da cor de
        // fundo (mesmo motivo de MesaVirtualBoard::estiloGradeOverlay(),
        // não repetido aqui: o background de um elemento sempre pinta
        // atrás de QUALQUER filho dele, não importa z-index -- com uma
        // imagem de fundo (um <img>, um filho), a grade ficava escondida
        // atrás dela se continuasse no mesmo background-image do
        // viewport. z-[1] no blade, acima da imagem que é z-[0]).
        estiloGradeOverlay(gridTipo) {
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

            if (!camadas.length) return 'display: none;';

            return `background-image: ${camadas.join(', ')}; background-size: ${tamanhos.join(', ')}; background-position: ${posicoes.join(', ')};`;
        },

        {{--
            Imagem do mapa -- mesmo mecanismo de MesaVirtualBoard::
            estiloImagemFundo()/ajustarEscalaFundo()/iniciarArrasteFundo()/
            iniciarAjusteFundo()/cancelarAjusteFundo()/salvarAjusteFundo(),
            não repetido aqui (ver comentários grandes lá). fundoLargura/
            fundoAltura são o tamanho da imagem em unidade de MUNDO
            (célula, não pixel); fundoOffsetX/Y são o deslocamento da
            imagem em unidade de mundo, independente da câmera.
        --}}
        estiloImagemFundo() {
            const escala = this.escalaAtual();
            const largura = this.fundoLargura * escala;
            const altura = this.fundoAltura * escala;

            const screenX = (this.fundoOffsetX - this.camX) * escala;
            const screenY = (this.fundoOffsetY - this.camY) * escala;

            return `left: calc(50% + ${screenX}px); top: calc(50% + ${screenY}px); width: ${largura}px; height: ${altura}px;`;
        },

        ajustarEscalaFundo(direcao) {
            const fator = direcao > 0 ? 1 / 0.9 : 0.9;
            this.fundoLargura = Math.max(0.5, Math.min(4000, this.fundoLargura * fator));
            this.fundoAltura = Math.max(0.5, Math.min(4000, this.fundoAltura * fator));
        },

        iniciarArrasteFundo(event) {
            event.preventDefault();
            this.arrastandoFundo = true;

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;

            this.fundoPanInicio = { x: clientX, y: clientY, offsetX: this.fundoOffsetX, offsetY: this.fundoOffsetY };
        },

        {{--
            Alças de redimensionar -- mesmo mecanismo de
            MesaVirtualBoard::iniciarRedimensionarFundo()/
            atualizarRedimensionarFundo()/estiloAlcaFundo(), não repetido
            aqui.
        --}}
        iniciarRedimensionarFundo(event, tipo) {
            event.preventDefault();
            event.stopPropagation();
            this.redimensionandoFundo = tipo;

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;

            this.fundoResizeInicio = {
                x: clientX, y: clientY,
                largura: this.fundoLargura, altura: this.fundoAltura,
                offsetX: this.fundoOffsetX, offsetY: this.fundoOffsetY,
            };
        },

        atualizarRedimensionarFundo(event) {
            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const escala = this.escalaAtual();
            const ini = this.fundoResizeInicio;
            const tipo = this.redimensionandoFundo;
            const MIN = 0.5;

            const dxMundo = (clientX - ini.x) / escala;
            const dyMundo = (clientY - ini.y) / escala;

            if (tipo === 'e' || tipo === 'w' || tipo === 'n' || tipo === 's') {
                if (tipo === 'e') {
                    this.fundoLargura = Math.max(MIN, ini.largura + dxMundo);
                } else if (tipo === 'w') {
                    const nova = Math.max(MIN, ini.largura - dxMundo);
                    this.fundoOffsetX = ini.offsetX + (ini.largura - nova);
                    this.fundoLargura = nova;
                } else if (tipo === 's') {
                    this.fundoAltura = Math.max(MIN, ini.altura + dyMundo);
                } else {
                    const nova = Math.max(MIN, ini.altura - dyMundo);
                    this.fundoOffsetY = ini.offsetY + (ini.altura - nova);
                    this.fundoAltura = nova;
                }
                return;
            }

            const fatorX = 1 + (tipo.includes('e') ? dxMundo : -dxMundo) / ini.largura;
            const fatorY = 1 + (tipo.includes('s') ? dyMundo : -dyMundo) / ini.altura;
            const fator = Math.max(MIN / ini.largura, MIN / ini.altura, Math.abs(fatorX - 1) > Math.abs(fatorY - 1) ? fatorX : fatorY);

            const novaLargura = Math.max(MIN, ini.largura * fator);
            const novaAltura = Math.max(MIN, ini.altura * fator);

            this.fundoLargura = novaLargura;
            this.fundoAltura = novaAltura;
            this.fundoOffsetX = tipo.includes('w') ? ini.offsetX + (ini.largura - novaLargura) : ini.offsetX;
            this.fundoOffsetY = tipo.includes('n') ? ini.offsetY + (ini.altura - novaAltura) : ini.offsetY;
        },

        // posição de uma alça -- pontoTelaParede() já devolve o pixel
        // ABSOLUTO (viewportW/2 embutido), sem calc(50%) nenhum por cima
        // (ver comentário grande na mesma função do board).
        estiloAlcaFundo(ponto) {
            const x = ponto.includes('w') ? this.fundoOffsetX : (ponto.includes('e') ? this.fundoOffsetX + this.fundoLargura : this.fundoOffsetX + this.fundoLargura / 2);
            const y = ponto.includes('n') ? this.fundoOffsetY : (ponto.includes('s') ? this.fundoOffsetY + this.fundoAltura : this.fundoOffsetY + this.fundoAltura / 2);

            const p = this.pontoTelaParede(x, y);

            return `left: ${p.x}px; top: ${p.y}px;`;
        },

        iniciarAjusteFundo() {
            this.fundoLarguraSalva = this.fundoLargura;
            this.fundoAlturaSalva = this.fundoAltura;
            this.fundoOffsetXSalva = this.fundoOffsetX;
            this.fundoOffsetYSalva = this.fundoOffsetY;
            this.ajustandoFundo = true;
        },

        cancelarAjusteFundo() {
            this.fundoLargura = this.fundoLarguraSalva;
            this.fundoAltura = this.fundoAlturaSalva;
            this.fundoOffsetX = this.fundoOffsetXSalva;
            this.fundoOffsetY = this.fundoOffsetYSalva;
            this.ajustandoFundo = false;
        },

        salvarAjusteFundo() {
            $wire.salvarCalibracaoFundo(this.fundoLargura, this.fundoAltura, this.fundoOffsetX, this.fundoOffsetY);
            this.fundoLarguraSalva = this.fundoLargura;
            this.fundoAlturaSalva = this.fundoAltura;
            this.fundoOffsetXSalva = this.fundoOffsetX;
            this.fundoOffsetYSalva = this.fundoOffsetY;
            this.ajustandoFundo = false;
        },
    }"
    x-init="altoContraste = document.documentElement.classList.contains('alto-contraste'); $nextTick(() => { atualizarTamanhoViewport(); carregarConfigFundoInicial(); })"
    @alto-contraste-mudou.window="altoContraste = $event.detail.ativo"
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

        <button type="button" wire:click="iniciarEdicaoDetalhes" @click="configMapaAberta = false; cancelarAjusteFundo()"
            class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
            Editar detalhes
        </button>
    </div>

    <div class="relative flex flex-row items-start gap-3">
        <div class="flex shrink-0 flex-col gap-1.5 rounded border border-accent/20 bg-ink/60 p-1.5 backdrop-blur-sm">
            <button type="button" @click="configMapaAberta = !configMapaAberta; if (! configMapaAberta) cancelarAjusteFundo()" wire:click="$set('editandoDetalhes', false)"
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

            <button type="button" @click="celulasSelecionadas = []; configMapaAberta = false; cancelarAjusteFundo()" wire:click="$set('ferramenta', 'mover'); $set('editandoDetalhes', false)"
                title="Mover câmera"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $ferramenta === 'mover' ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                    <path d="M8 1v14M1 8h14"/>
                    <path d="M8 1L6.3 2.8M8 1l1.7 1.8M8 15l-1.7-1.8M8 15l1.7-1.8M1 8l1.8-1.7M1 8l1.8 1.7M15 8l-1.8-1.7M15 8l-1.8 1.7"/>
                </svg>
            </button>

            <button type="button" @click="celulasSelecionadas = []; configMapaAberta = false; cancelarAjusteFundo()" wire:click="$set('ferramenta', 'parede'); $set('editandoDetalhes', false)"
                title="Parede"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $ferramenta === 'parede' ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
                    <rect x="2" y="6" width="5" height="8" rx=".5"/><rect x="9" y="2" width="5" height="12" rx=".5"/>
                </svg>
            </button>

            <button type="button" @click="configMapaAberta = false; cancelarAjusteFundo()" wire:click="$set('ferramenta', 'sala'); $set('editandoDetalhes', false)"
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
                    <button type="button"
                        @click="$wire.salvarImagemFundo().then(novoFundo => {
                            fundoLargura = fundoLarguraSalva = novoFundo.largura;
                            fundoAltura = fundoAlturaSalva = novoFundo.altura;
                            fundoOffsetX = fundoOffsetXSalva = novoFundo.offsetX;
                            fundoOffsetY = fundoOffsetYSalva = novoFundo.offsetY;
                            ajustandoFundo = false;
                        })"
                        wire:loading.attr="disabled" wire:target="novaImagemFundo,salvarImagemFundo"
                        class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 disabled:opacity-50">
                        Enviar fundo
                    </button>
                    @if ($layout->imagem_fundo)
                        <button type="button"
                            @click="if (! confirm('Remover a imagem de fundo?')) return;
                                $wire.removerImagemFundo().then(() => { ajustandoFundo = false })"
                            class="rounded border border-ember/40 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                            Remover
                        </button>
                    @endif
                </div>
                @error('novaImagemFundo') <span class="text-[.72rem] text-ember">{{ $message }}</span> @enderror

                @if ($layout->imagem_fundo)
                    <div class="border-t border-white/10 pt-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" @click="iniciarAjusteFundo()" x-show="! ajustandoFundo"
                                class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                                Ajustar posição/tamanho
                            </button>
                            <template x-if="ajustandoFundo">
                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button" @click="salvarAjusteFundo()"
                                        class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                                        Salvar ajuste
                                    </button>
                                    <button type="button" @click="cancelarAjusteFundo()"
                                        class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/40 transition-colors hover:text-parchment/70">
                                        Cancelar
                                    </button>
                                </div>
                            </template>
                        </div>
                        <p class="mt-2 text-[.75rem] italic text-parchment/30" x-show="ajustandoFundo" x-cloak>
                            Arraste a imagem no tabuleiro pra reposicionar e use a roda do mouse pra redimensionar.
                        </p>
                    </div>
                @endif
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
                {{--
                    data-fundo-config carrega o config_json['fundo'] inicial
                    pra carregarConfigFundoInicial() ler em x-init -- ver o
                    comentário grande perto de fundoLargura no x-data (e o
                    equivalente em MesaVirtualBoard::estiloImagemFundo())
                    sobre por que esse valor nunca pode aparecer direto no
                    texto do atributo x-data/x-init do elemento raiz.
                --}}
                data-fundo-config="{{ json_encode($layout->config_json['fundo'] ?? null) }}"
                @wheel.prevent="ajustandoFundo ? ajustarEscalaFundo($event.deltaY < 0 ? 1 : -1) : ajustarZoom($event.deltaY < 0 ? 0.15 : -0.15)"
                @mousedown="iniciarAcao($event)"
                @touchstart="iniciarAcao($event)"
                class="relative aspect-square w-full max-w-3xl overflow-hidden rounded border border-accent/25 bg-[#0d0d14] shadow-inner"
                :class="ajustandoFundo ? 'cursor-move' : ($wire.ferramenta === 'parede' ? 'cursor-crosshair' : ($wire.ferramenta === 'sala' ? 'cursor-cell' : 'cursor-grab active:cursor-grabbing'))"
            >
                @if ($imagemFundoUrl)
                    <img :src="{{ Js::from($imagemFundoUrl) }}"
                        :style="estiloImagemFundo()"
                        draggable="false"
                        class="pointer-events-none absolute z-[0] max-w-none select-none"
                    >
                @endif

                @if ($layout->grid_tipo !== 'sem_grid')
                    <div :style="estiloGradeOverlay('{{ $layout->grid_tipo }}')"
                        class="pointer-events-none absolute inset-0 z-[1]"
                    ></div>
                @endif

                @if ($imagemFundoUrl)
                    <template x-if="ajustandoFundo">
                        <div>
                            <template x-for="ponto in ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w']" :key="'alca-fundo-' + ponto">
                                <div
                                    @mousedown="iniciarRedimensionarFundo($event, ponto)"
                                    @touchstart="iniciarRedimensionarFundo($event, ponto)"
                                    :style="estiloAlcaFundo(ponto)"
                                    :class="{
                                        'cursor-nwse-resize': ponto === 'nw' || ponto === 'se',
                                        'cursor-nesw-resize': ponto === 'ne' || ponto === 'sw',
                                        'cursor-ns-resize': ponto === 'n' || ponto === 's',
                                        'cursor-ew-resize': ponto === 'e' || ponto === 'w',
                                    }"
                                    class="absolute z-[1] h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-sm border border-accent bg-ink"
                                ></div>
                            </template>
                        </div>
                    </template>
                @endif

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
