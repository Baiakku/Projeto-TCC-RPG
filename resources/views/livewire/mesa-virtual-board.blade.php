@php
    $statusLabels = [
        'preparando'   => 'Preparando',
        'aguardando'   => 'Aguardando jogadores',
        'em_andamento' => 'Em andamento',
        'encerrado'    => 'Encerrada',
    ];

    $imagemFundoUrl = $mesa->imagem_fundo ? \Illuminate\Support\Facades\Storage::url($mesa->imagem_fundo) : null;
    $ehHex = $mesa->grid_tipo === 'hexagonal';
@endphp

<div
    x-data="{
        {{--
            ATENÇÃO -- todo este bloco (código JS e comentários) vive dentro
            de um atributo HTML delimitado por ASPAS DUPLAS. Nunca escreva "
            literal aqui dentro, nem em comentário, nem escapada com \" --
            o HTML não entende esse tipo de escape e fecha o atributo no
            meio, quebrando a página inteira. Use aspas simples ou ` sempre
            que precisar de string/citação aqui dentro.
        --}}
        // câmera: zoom e a posição (em unidades de mundo, sem limite pra
        // nenhum lado) que está no CENTRO da tela -- 1 unidade = 1 célula.
        zoom: 1,
        camX: 0,
        camY: 0,
        CELULA_PX: 64,

        // constantes fixas por sessão (não mudam durante o uso da página)
        // -- usadas pela ferramenta Borracha pra saber se ela PODE apagar
        // um traço de outra pessoa sem precisar ir no servidor perguntar a
        // cada arrastão de mouse (ver tentarApagarEm()).
        meuUserId: {{ (int) Auth::id() }},
        souMestre: {{ $papel === 'mestre' ? 'true' : 'false' }},

        arrastando: null,
        posicoesLocais: {},

        arrastandoCamera: false,
        panInicio: { x: 0, y: 0, camX: 0, camY: 0 },

        // Estrutura 'armada' (selecionada no painel Estruturas, esperando
        // o clique na mesa pra carimbar) -- { id, nome, paredes: [...] },
        // puramente client-side (Alpine), nunca vira estado do Livewire:
        // só existe enquanto o mestre está decidindo ONDE clicar; o
        // servidor só entra em cena no clique final (ver
        // posicionarEstruturaArmada() e MesaVirtualBoard::
        // posicionarEstrutura()). estruturaHoverMundo acompanha o mouse
        // (sem precisar de nenhum botão pressionado) só pra desenhar a
        // prévia fantasma dos segmentos na posição onde cairiam se
        // clicasse agora.
        estruturaArmada: null,
        estruturaHoverMundo: null,

        viewportW: 600,
        viewportH: 600,

        // ── imagem de fundo (mapa) -- ver estiloImagemFundo() mais abaixo ──
        // largura/altura/offset ATIVOS (o que está na tela agora,
        // inclusive enquanto o mestre ainda está arrastando/rolando/
        // redimensionando sem ter salvado) vs. a cópia SALVA (o que está
        // em config_json no banco) -- precisa das duas pra Cancelar
        // voltar exatamente pro que já estava, sem perder o valor só por
        // ter mexido e desistido. Tudo em unidade de MUNDO (célula), não
        // pixel -- largura/altura são literalmente o tamanho da imagem
        // em células, igual largura/altura do limite do mapa.
        //
        // Começam em valores NEUTROS fixos aqui -- NUNCA em algo lido de
        // config_json direto no texto deste x-data (ver
        // carregarConfigFundoInicial() mais abaixo pro valor de verdade).
        // Motivo: config_json muda sempre que o mestre salva um ajuste
        // (inclusive no PRIMEIRO envio de imagem, que preenche ele pela
        // primeira vez) -- se o número aparecesse aqui, o TEXTO deste
        // atributo x-data mudaria nesse morph. Reproduzido com Playwright:
        // nesse caso específico, logo depois do morph, @mousedown do
        // viewport (câmera, arrastar imagem, redimensionar -- QUALQUER
        // coisa) parava de responder, sem erro nenhum no console -- só
        // voltava a funcionar se os valores no x-data nunca mudassem de
        // texto entre renders. Suspeita: o morph via Alpine.morph(), ao
        // notar o PRÓPRIO atributo x-data mudar de texto no elemento
        // raiz, reinicializa o componente inteiro sem limpar direito os
        // listeners @mousemove.window/@mouseup.window já presos em
        // `window` da instância antiga -- a instância nova (com os dados
        // certos) nunca recebe esses eventos, só a órfã (sempre com os
        // valores INICIAIS, nunca atualizados). Não é um bug só deste
        // recurso -- qualquer prop derivada de um Model (não de uma
        // property pública simples do Livewire) teria o mesmo problema
        // se fosse parar direto no texto do x-data. Ver docs/
        // decisoes-estruturais.md.
        fundoLargura: 10,
        fundoAltura: 10,
        fundoOffsetX: 0,
        fundoOffsetY: 0,
        fundoLarguraSalva: 10,
        fundoAlturaSalva: 10,
        fundoOffsetXSalva: 0,
        fundoOffsetYSalva: 0,

        // Espelha a classe .alto-contraste do <html> (ver resources/css/
        // app.css e resources/js/alto-contraste.js) numa propriedade
        // reativa do Alpine. Precisa disso -- e não só ler
        // document.documentElement.classList direto dentro de
        // hexSvgDataUri()/estiloGradeOverlay() -- porque o botão que liga/
        // desliga fica num componente Alpine DIFERENTE (sidebar), fora
        // dessa árvore de x-data; mudar uma classe do DOM por fora não
        // avisa esse Alpine de nada, e o :style da grade só recalcula
        // quando ALGUMA propriedade reativa muda. O listener no x-init
        // abaixo é o que faz a ponte quando o botão é clicado com essa
        // página já aberta.
        altoContraste: false,

        // lido de um data-attribute num elemento FILHO (nunca do texto
        // deste x-data -- ver comentário acima), uma vez só, em x-init.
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

        ajustandoFundo: false,
        arrastandoFundo: false,
        fundoPanInicio: { x: 0, y: 0, offsetX: 0, offsetY: 0 },

        // alça sendo arrastada agora -- null ou uma string com os pontos
        // cardeais que ela controla ('n'/'s'/'e'/'w' pras bordas do meio,
        // 'nw'/'ne'/'sw'/'se' pros cantos). Ver estiloAlcaFundo() e
        // atualizarRedimensionarFundo() mais abaixo.
        redimensionandoFundo: null,
        fundoResizeInicio: { x: 0, y: 0, largura: 0, altura: 0, offsetX: 0, offsetY: 0 },

        atualizarTamanhoViewport() {
            if (!this.$refs.viewport) return;
            const rect = this.$refs.viewport.getBoundingClientRect();
            this.viewportW = rect.width;
            this.viewportH = rect.height;
        },

        {{--
            ResizeObserver no próprio viewport, não só @resize.window --
            abrir o painel de detalhes do token (clicar num token) encolhe
            o tabuleiro de verdade (ele é flex-1 ao lado do painel, que
            nasce com lg:w-80), mas isso é um reflow INTERNO da página, não
            um resize da JANELA -- @resize.window nunca disparava nesse
            caso, viewportW/H ficavam presos no valor de antes do painel
            abrir. Paredes/botões de porta/marcador de excluir/rótulos de
            régua (pontoTelaParede() e tudo que usa ela) são posicionados
            em pixel cru a partir de viewportW/H, não em calc(50%) como
            estiloToken()/estiloFundo() (ver comentário gigante em
            estiloFundo() logo abaixo) -- com o valor desatualizado, cada
            parede ficava "presa" na posição de quando o painel ainda
            não tinha aberto, destacada do resto da mesa (que continua
            calc(50%), sempre correto) -- exatamente o "diferença de onde
            clica e onde aparece" que o usuário reportou. ResizeObserver
            cobre QUALQUER mudança de tamanho do elemento em si, não
            importa a causa (janela, painel lateral, outro painel
            flutuante que vier a existir depois) -- não depende de alguém
            lembrar de chamar atualizarTamanhoViewport() de novo toda vez
            que um novo painel for adicionado no futuro. Ver docs/
            decisoes-estruturais.md.
        --}}
        iniciarObservadorViewport() {
            if (!this.$refs.viewport || typeof ResizeObserver === 'undefined') return;

            new ResizeObserver(() => this.atualizarTamanhoViewport()).observe(this.$refs.viewport);
        },

        // Sempre um número inteiro de pixels -- usado em TUDO (token,
        // fundo, arraste), nunca só o produto puro. Se o fundo (que é uma
        // imagem/gradiente repetido) usasse um tamanho de célula fracionário
        // tipo 83.2px, cada repetição do padrão ia acumular um pouquinho de
        // erro de arredondamento do navegador, e depois de várias repetições
        // aparecem costuras/hexágonos tortos no meio da grade. Arredondando
        // pra um inteiro fixo, cada ladrilho do padrão tem exatamente o
        // mesmo tamanho sempre, sem acumular erro nenhum.
        escalaAtual() {
            return Math.round(this.CELULA_PX * this.zoom);
        },

        arrasteInicio: null,
        arrasteMoveu: false,
        // posição de MUNDO do token no instante em que o arraste começou
        // (ver iniciarArraste()) -- usado só pra mostrar quantas casas
        // ele já andou, comparando contra a posição atual (posicoesLocais)
        // enquanto ainda está arrastando.
        arrasteInicioMundo: null,

        arrastandoTamanho: 1,

        celulasSelecionadas: [],
        fogNomeGrupoNovo: '',

        // pincéis 'ocultar' e 'selecionar': arraste-retângulo em vez de
        // pintura célula-a-célula (ver iniciarRetanguloFog() e vizinhos).
        retanguloFogAtivo: false,
        retanguloFogInicio: null,
        retanguloFogAtual: null,
        // guardado no início do arraste (iniciarRetanguloFog) -- mover() só
        // repassa o $event pro atualizarRetanguloFog(), sem saber o tipo de
        // grade, então precisa estar em algum lugar acessível sem precisar
        // furar essa cadeia de chamadas com mais um parâmetro.
        retanguloFogGridTipo: 'quadrado',

        desenhandoParede: false,
        paredeInicio: null,
        paredeFimAtual: null,
        // guardado no início do arraste (iniciarDesenhoParede) -- mesmo
        // motivo de retanguloFogGridTipo acima: atualizarDesenhoParede()
        // só recebe o $event, sem saber o tipo de grade.
        paredeGridTipo: 'quadrado',

        // régua de medição (linha/cone/círculo) e desenho livre -- ao
        // contrário de paredes/névoa, mestre E jogador usam isso, e não
        // guarda nenhum estado privilegiado de servidor, então fica
        // inteiramente aqui no Alpine (nunca uma prop Livewire). Dois
        // botões/painéis separados na barra (Régua e Desenhar), mas os
        // dois só setam a MESMA desenhoFerramenta -- todo o resto do
        // arquivo (arraste, geometria, contagem de acerto, renderização)
        // não sabe nem precisa saber qual botão foi clicado.
        desenhoPainelAberto: false,
        desenharPainelAberto: false,
        desenhoFerramenta: null, // null | 'linha' | 'cone' | 'circulo' | 'livre' | 'borracha'
        desenhoPersistente: false,
        desenhandoForma: false,
        desenhoInicio: null,
        desenhoAtual: null,
        // guardado no início do arraste (iniciarDesenhoForma) -- mesmo
        // motivo de retanguloFogGridTipo/paredeGridTipo acima:
        // atualizarDesenhoForma() só recebe o $event, sem saber o tipo de
        // grade. Usado só pra ENCAIXAR início/fim da régua (linha/cone/
        // círculo) na célula mais próxima -- ver pontoReguaEncaixado().
        desenhoGridTipo: 'quadrado',
        desenhoPontosLivres: [],
        // snapshot de posição dos tokens no instante em que o arraste
        // começou (ver iniciarDesenhoForma()) -- usado só pra já contar/
        // destacar tokens atingidos ENQUANTO arrasta, sem esperar o
        // servidor; os desenhos já SALVOS usam sempre o desenhosJson mais
        // recente vindo do render(), não este snapshot.
        desenhoTokensSnapshot: [],
        // mesma ideia, mas com a lista de desenhos 'livre' já salvos --
        // usado só pela ferramenta Borracha (tentarApagarEm()) pra saber
        // que traços existem e apagar cada um no máximo uma vez por
        // arrastão, mesmo que o cursor passe por cima dele várias vezes
        // antes do servidor confirmar a remoção.
        desenhoDesenhosSnapshot: [],
        // desenhos já salvos/transmitidos, pro destaque de 'atingido' de
        // cada token (tokenDestacado()) -- preenchido por UM elemento
        // oculto logo antes do loop dos tokens (ver lá o porquê de não
        // injetar o literal direto no :class de cada token).
        desenhosAtivos: [],

        iniciarArraste(id, event, tamanho, worldX, worldY) {
            event.preventDefault();
            this.arrastando = id;
            this.arrastandoTamanho = tamanho;
            this.arrasteMoveu = false;
            this.arrasteInicioMundo = { x: worldX, y: worldY };

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            this.arrasteInicio = { x: clientX, y: clientY };
        },

        // Distância (em unidades de mundo) já percorrida no arraste atual --
        // null se não tiver arrastando de verdade (só um clique, sem mover)
        // ainda. Reaproveita formatarTamanho() (mesma função da régua) pra
        // formatar como quadrados/hexágonos/metros conforme o grid.
        //
        // Mede até a célula onde o token vai ENCAIXAR ao soltar (mesma
        // conta de soltar(), via calcularCelula()), não até o pixel cru do
        // cursor (posicoesLocais, que só serve pra o TOKEN seguir o mouse
        // suavemente na tela) -- sem isso, o rótulo 'N casas' oscilava com
        // ruído de fração de célula em vez de bater com o tanto que o
        // token de fato anda ao ser solto ali. arrasteInicioMundo já vem
        // sempre encaixado (é a posição confirmada pelo servidor).
        distanciaArrasteAtual(gridTipo) {
            if (this.arrastando === null || !this.arrasteMoveu || !this.arrasteInicioMundo) return null;

            const atual = this.posicoesLocais[this.arrastando];
            if (!atual) return null;

            const celulaAtual = this.calcularCelula(atual.x, atual.y, gridTipo, this.arrastandoTamanho);

            return Math.hypot(celulaAtual.x - this.arrasteInicioMundo.x, celulaAtual.y - this.arrasteInicioMundo.y);
        },

        // Raio (em pixels de tela) do círculo/imagem do token, na escala
        // atual -- mesma conta de estiloToken(). Usado pra afastar o rastro
        // e o rótulo de distância da borda de baixo do token: um token
        // grande (3=enorme, 4=descomunal) tem um raio bem maior que o
        // deslocamento fixo que o rótulo usava antes, e acabava cobrindo o
        // próprio texto 'N casas' -- ver docs/decisoes-estruturais.md.
        raioTokenPx(tamanho) {
            const escala = this.escalaAtual();
            const base = Math.max(14, Math.min(80, escala * 0.7));
            return (base * (tamanho || 1)) / 2;
        },

        iniciarPanCamera(event) {
            if (this.arrastando !== null) return;
            event.preventDefault();
            this.arrastandoCamera = true;

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;

            this.panInicio = { x: clientX, y: clientY, camX: this.camX, camY: this.camY };
        },

        // roteia o mousedown/touchstart do tabuleiro -- extraído de um
        // ternário encadeado gigante direto no atributo (uma condição por
        // ferramenta, 6 ao todo) que virou ilegível depois de somar
        // ajustandoFundo como mais uma camada -- função nomeada de verdade
        // é só mais fácil de ler/alterar/depurar que isso. gridTipo/
        // tokensPosJson/desenhosJson continuam vindo como ARGUMENTO do
        // blade (não lidos de uma prop Livewire aqui dentro), mesmo motivo
        // de sempre: o texto do atributo precisa mudar quando o servidor
        // muda esses valores, pra o Livewire perceber e o Alpine reavaliar.
        iniciarAcaoViewport(event, gridTipo, tokensPosJson, desenhosJson) {
            if (event.button === 2) return this.iniciarPanCamera(event);
            if (this.ajustandoFundo) return this.iniciarArrasteFundo(event);
            if (this.estruturaArmada !== null) return this.posicionarEstruturaArmada(event, gridTipo);
            if (this.$wire.editandoParedes) return this.iniciarDesenhoParede(event, gridTipo);
            if (this.$wire.editandoFog) return this.iniciarRetanguloFog(event, gridTipo);
            if (this.desenhoFerramenta) return this.iniciarDesenhoForma(event, this.desenhoFerramenta, tokensPosJson, desenhosJson, gridTipo);

            return this.iniciarPanCamera(event);
        },

        // Converte um ponto do MUNDO no índice (col, row) da célula
        // hexagonal que contém esse ponto -- mesma matemática de
        // calcularCelula('hexagonal', ...) acima e do backend
        // App\Models\MesaVirtual::celulaHexagonal(), só que devolve o
        // ÍNDICE inteiro da célula (pra guardar de forma estável em
        // MesaFogCelula/celulasSelecionadas -- comparar dois CENTROS teria
        // erro de ponto flutuante, comparar dois índices inteiros com ===
        // é seguro).
        celulaHexIndice(x, y) {
            const ESPACAMENTO = 0.8660254037844386;
            const row = Math.round(y / ESPACAMENTO - 0.5);
            const offset = (row % 2 !== 0) ? 0.5 : 0;
            const col = Math.round(x - offset - 0.5);

            return { x: col, y: row };
        },

        // Caminho inverso de celulaHexIndice() -- centro (em unidades de
        // mundo) da célula hexagonal a partir do índice (col, row) dela.
        // Usado só pra DESENHAR (posicionar um <div> no centro da célula);
        // celulaHexIndice() é o único lugar que decide qual célula é qual.
        hexIndiceParaMundo(col, row) {
            const ESPACAMENTO = 0.8660254037844386;
            const ALTURA = 1.1547005383792517;
            const offset = (row % 2 !== 0) ? 0.5 : 0;

            return { x: col + 0.5 + offset, y: row * ESPACAMENTO + (ALTURA / 2) };
        },

        // Índice de célula genérico -- pro pincel de névoa/seleção usar em
        // vez de floor() cru, que só faz sentido em grade quadrada. Sem
        // grade nenhuma cai no mesmo floor() de quadrado: não existe célula
        // de verdade ali, mas o pincel precisa de ALGUMA unidade discreta
        // pra desenhar em cima. NUNCA aspas duplas aqui dentro (nem em
        // comentário) -- esse bloco inteiro vive dentro do atributo x-data,
        // delimitado por aspas duplas; uma aspa dupla literal aqui fecha o
        // atributo no meio e quebra a página inteira (foi exatamente esse
        // bug, achado com o layout hexagonal).
        celulaIndiceGenerica(x, y, gridTipo) {
            if (gridTipo === 'hexagonal') return this.celulaHexIndice(x, y);

            return { x: Math.floor(x), y: Math.floor(y) };
        },

        // Vértice do hexágono (dos 6 da célula que contém o ponto) mais
        // próximo de (x, y) -- pra encaixar ponta de parede na quina do
        // hexágono, equivalente ao Math.round() de quadrado (que encaixa
        // no CANTO da célula). Um hexágono não tem 'canto = coordenada
        // inteira arredondada': os 6 vértices ficam espalhados ao redor do
        // CENTRO da célula (ver hexIndiceParaMundo() acima), então é
        // preciso calcular os 6 e escolher o mais perto.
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

        // Clique (não arraste -- um único mousedown já basta) que confirma
        // ONDE carimbar a estrutura armada -- reaproveita pontoParedeGenerico()
        // pra encaixar a origem no mesmo tipo de ponto que uma ponta de
        // parede usaria, mantendo os segmentos carimbados alinhados à
        // grade da mesa.
        posicionarEstruturaArmada(event, gridTipo) {
            event.preventDefault();

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const mundo = this.telaParaMundo(clientX, clientY);
            const ponto = this.pontoParedeGenerico(mundo.x, mundo.y, gridTipo);

            $wire.call('posicionarEstrutura', this.estruturaArmada.id, ponto.x, ponto.y);
            this.estruturaArmada = null;
            this.estruturaHoverMundo = null;
        },

        // névoa de guerra: os três pincéis usam este arraste-retângulo (ver
        // finalizarRetanguloFog() logo abaixo pro que acontece ao soltar).
        // Só entra nesse modo quando o painel de edição da névoa está
        // aberto -- ver o mousedown/touchstart do viewport logo abaixo.
        iniciarRetanguloFog(event, gridTipo) {
            event.preventDefault();

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const mundo = this.telaParaMundo(clientX, clientY);
            const celula = this.celulaIndiceGenerica(mundo.x, mundo.y, gridTipo);

            this.retanguloFogGridTipo = gridTipo;
            this.retanguloFogAtivo = true;
            this.retanguloFogInicio = celula;
            this.retanguloFogAtual = celula;
        },

        atualizarRetanguloFog(event) {
            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const mundo = this.telaParaMundo(clientX, clientY);

            this.retanguloFogAtual = this.celulaIndiceGenerica(mundo.x, mundo.y, this.retanguloFogGridTipo);
        },

        // Lista de células (índice {x,y}, quadrado OU hexagonal conforme
        // retanguloFogGridTipo) dentro do retângulo sendo arrastado agora --
        // reaproveitada tanto pela prévia ao vivo em grade hexagonal (ver o
        // x-for no template, grade quadrada continua usando 1 <div> só via
        // estiloRetanguloFog(), mais barato pra área grande) quanto pelo
        // pincel 'selecionar' abaixo, que soma/tira exatamente estas mesmas
        // células.
        celulasRetanguloFogPreview() {
            const inicio = this.retanguloFogInicio;
            const fim = this.retanguloFogAtual;
            if (!inicio || !fim) return [];

            const x1 = Math.min(inicio.x, fim.x);
            const x2 = Math.max(inicio.x, fim.x);
            const y1 = Math.min(inicio.y, fim.y);
            const y2 = Math.max(inicio.y, fim.y);

            const celulas = [];
            for (let x = x1; x <= x2; x++) {
                for (let y = y1; y <= y2; y++) {
                    celulas.push({ x, y });
                }
            }

            return celulas;
        },

        finalizarRetanguloFog() {
            const inicio = this.retanguloFogInicio;
            const fim = this.retanguloFogAtual;
            this.retanguloFogAtivo = false;
            this.retanguloFogInicio = null;
            this.retanguloFogAtual = null;

            if (!inicio || !fim) return;

            const x1 = Math.min(inicio.x, fim.x);
            const x2 = Math.max(inicio.x, fim.x);
            const y1 = Math.min(inicio.y, fim.y);
            const y2 = Math.max(inicio.y, fim.y);

            if ($wire.fogPincel === 'selecionar') {
                // puramente local -- não mexe no estado revelado/oculto de
                // nenhuma célula no banco, só vira grupo quando o mestre
                // clicar 'Salvar grupo'.
                //
                // A CÉLULA ONDE O ARRASTE COMEÇOU decide o sentido do
                // arraste inteiro (igual pincel de seleção do Photoshop/
                // Excel): começou numa célula JÁ marcada -> o arraste
                // inteiro APAGA (só tira, nunca adiciona); começou numa
                // célula livre -> o arraste inteiro MARCA (só adiciona,
                // nunca tira). Sem isso, arrastar um retângulo que cobre ao
                // mesmo tempo células já marcadas E livres inverteria cada
                // uma pro lado oposto dentro do MESMO arraste -- resultado
                // confuso, sem sentido único pra aquele gesto.
                const inicioJaMarcado = this.celulasSelecionadas.some(c => c.x === inicio.x && c.y === inicio.y);

                for (let x = x1; x <= x2; x++) {
                    for (let y = y1; y <= y2; y++) {
                        const idx = this.celulasSelecionadas.findIndex(c => c.x === x && c.y === y);
                        if (inicioJaMarcado) {
                            if (idx !== -1) this.celulasSelecionadas.splice(idx, 1);
                        } else if (idx === -1) {
                            this.celulasSelecionadas.push({ x, y });
                        }
                    }
                }
                return;
            }

            // 'revelar' ou 'ocultar' -- a área inteira passa a refletir o
            // pincel escolhido no banco (ver
            // MesaVirtualBoard::aplicarRetanguloFog()), nunca um mix dos
            // dois estados dentro do mesmo retângulo.
            $wire.aplicarRetanguloFog(x1, y1, x2, y2);
        },

        // retângulo de prévia (1 div só, não célula por célula) enquanto o
        // mestre arrasta -- cresce/encolhe seguindo o mouse em tempo real.
        estiloRetanguloFog(inicio, atual) {
            if (!inicio || !atual) return 'display:none;';

            const escala = this.escalaAtual();
            const x1 = Math.min(inicio.x, atual.x);
            const x2 = Math.max(inicio.x, atual.x) + 1;
            const y1 = Math.min(inicio.y, atual.y);
            const y2 = Math.max(inicio.y, atual.y) + 1;

            const screenX = (x1 - this.camX) * escala;
            const screenY = (y1 - this.camY) * escala;

            return `left: calc(50% + ${screenX}px); top: calc(50% + ${screenY}px); width: ${(x2 - x1) * escala}px; height: ${(y2 - y1) * escala}px;`;
        },

        // paredes: clique-e-arraste desenha 1 segmento, encaixando as duas
        // pontas no ponto da grade mais próximo -- canto (número inteiro de
        // unidade de mundo) em grade quadrada, vértice do hexágono em
        // grade hexagonal (ver pontoParedeGenerico() acima) -- só entra
        // nesse modo quando o painel de Paredes está aberto (ver
        // mousedown/touchstart do viewport).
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

            $wire.criarParede(inicio.x, inicio.y, fim.x, fim.y);
        },

        // pixel de tela pro ponto médio de uma parede (mundo -> tela, mesma
        // conta do estiloToken()) -- usado só pro marcador de exclusão.
        pontoTelaParede(x, y) {
            const escala = this.escalaAtual();

            return {
                x: this.viewportW / 2 + (x - this.camX) * escala,
                y: this.viewportH / 2 + (y - this.camY) * escala,
            };
        },

        // Uma parede é uma div fina (ESPESSURA px de altura) esticada e
        // rotacionada pra ligar dois pontos -- gira em torno do canto
        // esquerdo (origin-left no blade = transform-origin: 0 50%), por
        // isso o top já sai deslocado meia espessura pra cima: assim o
        // pivô cai exatamente em cima do ponto 1, não no canto da div.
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

        // Contorno de referência VISUAL do tamanho do mapa (largura/
        // altura da mesa, em células, definidas no painel Layout) -- de
        // (0,0) até (largura, altura) em unidades de mundo. Não trava
        // token nem câmera, que continuam podendo ir além -- é só uma
        // marcação, mesmo espírito de pontoTelaParede()/estiloParede()
        // (canto absoluto, sem -translate, já que é um retângulo
        // alinhado aos eixos, não precisa de clip-path).
        estiloLimiteMapa(largura, altura) {
            const p1 = this.pontoTelaParede(0, 0);
            const p2 = this.pontoTelaParede(largura, altura);

            return `left: ${p1.x}px; top: ${p1.y}px; width: ${p2.x - p1.x}px; height: ${p2.y - p1.y}px;`;
        },

        estiloPontoParede(x1, y1, x2, y2) {
            const meio = this.pontoTelaParede((x1 + x2) / 2, (y1 + y2) / 2);

            return `left: ${meio.x}px; top: ${meio.y}px;`;
        },

        // ── régua de medição (linha/cone/círculo) e desenho livre ───────────

        corPorUsuario(userId) {
            const PALETA = ['#C9A84C', '#C0441A', '#6B9FD4', '#8B5CF6', '#10B981', '#EC4899', '#F59E0B', '#22D3EE'];

            if (!userId) return PALETA[0];

            return PALETA[userId % PALETA.length];
        },

        // Mesma conta de exibição de tamanho que o Blade usa pros desenhos
        // já salvos (ver o bloco PHP de tamanhoLabel na renderização dos
        // desenhos) -- duplicada aqui em JS só porque a prévia AO VIVO
        // (antes de soltar/salvar) não passa pelo servidor a cada
        // movimento do mouse, então não tem como pedir esse texto pronto
        // do PHP a tempo.
        formatarTamanho(distanciaMundo, gridTipo) {
            const formatarNumero = (n) => {
                const arredondado = Math.round(n * 10) / 10;
                return Number.isInteger(arredondado) ? String(arredondado) : arredondado.toFixed(1);
            };

            if (gridTipo === 'hexagonal') {
                return formatarNumero(distanciaMundo) + (distanciaMundo === 1 ? ' hexágono' : ' hexágonos');
            }

            if (gridTipo === 'sem_grid') {
                return formatarNumero(distanciaMundo * 1.5) + ' m';
            }

            return formatarNumero(distanciaMundo) + (distanciaMundo === 1 ? ' quadrado' : ' quadrados');
        },

        // Distância (em unidades de mundo) do desenho EM ANDAMENTO --
        // reaproveita montarDesenhoEmAndamento() em vez de reler
        // desenhoInicio/desenhoAtual direto, pra nunca calcular diferente
        // da forma que tokenAtingido() já usa pra esse mesmo desenho.
        tamanhoDesenhoEmAndamento() {
            const desenho = this.montarDesenhoEmAndamento();
            if (!desenho) return null;

            const d = desenho.dados;

            if (desenho.tipo === 'circulo') return d.raio;
            if (desenho.tipo === 'linha') return Math.hypot(d.x2 - d.x1, d.y2 - d.y1);
            if (desenho.tipo === 'cone') return Math.hypot(d.alvoX - d.origemX, d.alvoY - d.origemY);

            return null;
        },

        distanciaPontoSegmento(px, py, x1, y1, x2, y2) {
            const dx = x2 - x1;
            const dy = y2 - y1;
            const comprimentoAoQuadrado = dx * dx + dy * dy;

            if (comprimentoAoQuadrado === 0) return Math.hypot(px - x1, py - y1);

            let t = ((px - x1) * dx + (py - y1) * dy) / comprimentoAoQuadrado;
            t = Math.max(0, Math.min(1, t));

            return Math.hypot(px - (x1 + t * dx), py - (y1 + t * dy));
        },

        // Metade do ângulo total do cone -- 30° pra cada lado = 60° de
        // abertura (reduzido de 90°, largo demais). Compartilhado entre
        // pontosDesenhoCone() (desenha o triângulo) e tokenAtingido()
        // (testa acerto) -- os dois TÊM que usar o mesmo ângulo, senão o
        // desenho na tela mentiria sobre quem é atingido.
        metadeAnguloCone() {
            return Math.PI / 6;
        },

        // Testa se o CÍRCULO do token (centro tokenX/tokenY, raio
        // raioToken em unidades de mundo) toca a forma de um desenho
        // {tipo, dados} -- não só o ponto central: um token grande (ou
        // qualquer token na borda) conta como atingido se a BORDA dele já
        // encosta na régua, mesmo com o centro ainda fora. Roda
        // inteiramente no cliente (ver docs/decisoes-estruturais.md):
        // precisa funcionar já ENQUANTO a pessoa arrasta, antes de
        // qualquer round-trip.
        tokenAtingido(desenho, tokenX, tokenY, raioToken = 0) {
            const d = desenho.dados;

            if (desenho.tipo === 'circulo') {
                return Math.hypot(tokenX - d.origemX, tokenY - d.origemY) <= d.raio + raioToken;
            }

            if (desenho.tipo === 'linha') {
                return this.distanciaPontoSegmento(tokenX, tokenY, d.x1, d.y1, d.x2, d.y2) <= (d.largura / 2) + raioToken;
            }

            if (desenho.tipo === 'cone') {
                const dirX = d.alvoX - d.origemX;
                const dirY = d.alvoY - d.origemY;
                const comprimento = Math.hypot(dirX, dirY);
                if (comprimento === 0) return false;

                const anguloMetade = this.metadeAnguloCone();
                const anguloBase = Math.atan2(dirY, dirX);
                const p1x = d.origemX + comprimento * Math.cos(anguloBase - anguloMetade);
                const p1y = d.origemY + comprimento * Math.sin(anguloBase - anguloMetade);
                const p2x = d.origemX + comprimento * Math.cos(anguloBase + anguloMetade);
                const p2y = d.origemY + comprimento * Math.sin(anguloBase + anguloMetade);

                const vX = tokenX - d.origemX;
                const vY = tokenY - d.origemY;
                const distancia = Math.hypot(vX, vY);

                // centro já dentro do triângulo -- sempre acerto, com ou
                // sem raio.
                if (distancia <= comprimento) {
                    let diferenca = Math.abs(anguloBase - Math.atan2(vY, vX));
                    if (diferenca > Math.PI) diferenca = 2 * Math.PI - diferenca;
                    if (diferenca <= anguloMetade) return true;
                }

                // centro fora -- só conta se a BORDA do token (raioToken)
                // alcança algum dos 3 lados do triângulo do cone.
                if (raioToken <= 0) return false;

                const distanciaBorda = Math.min(
                    this.distanciaPontoSegmento(tokenX, tokenY, d.origemX, d.origemY, p1x, p1y),
                    this.distanciaPontoSegmento(tokenX, tokenY, p1x, p1y, p2x, p2y),
                    this.distanciaPontoSegmento(tokenX, tokenY, d.origemX, d.origemY, p2x, p2y),
                );

                return distanciaBorda <= raioToken;
            }

            // 'livre' é só anotação -- não participa de contagem de acerto.
            return false;
        },

        // tamanho do token (1=normal, 2=grande...) -> raio em unidades de
        // mundo -- 1 célula de tamanho ocupa 1 unidade de largura, então o
        // raio (do centro até a borda) é metade disso.
        raioToken(tamanho) {
            return (tamanho || 1) * 0.5;
        },

        tokensAtingidosPor(desenho, tokens) {
            return (tokens || []).filter(t => this.tokenAtingido(desenho, t.x, t.y, this.raioToken(t.tamanho)));
        },

        contarAtingidos(desenho, tokens) {
            return this.tokensAtingidosPor(desenho, tokens).length;
        },

        // Monta um objeto {tipo, dados} a partir do arraste EM ANDAMENTO
        // (antes de soltar/salvar) -- pra reaproveitar tokenAtingido() tanto
        // na prévia ao vivo quanto nos desenhos já persistidos, sem duplicar
        // a geometria.
        montarDesenhoEmAndamento() {
            if (!this.desenhandoForma || !this.desenhoFerramenta) return null;

            const inicio = this.desenhoInicio;
            const atual = this.desenhoAtual;
            if (!inicio || !atual) return null;

            if (this.desenhoFerramenta === 'linha') {
                // 0.2 (um quinto de célula) -- fina o bastante pra não
                // parecer um círculo curto quando arrastada pouco (1
                // célula inteira de espessura, testado, ficava larga
                // demais e virava uma pílula quase redonda pra
                // arrastes curtos).
                return { tipo: 'linha', dados: { x1: inicio.x, y1: inicio.y, x2: atual.x, y2: atual.y, largura: 0.2 } };
            }

            if (this.desenhoFerramenta === 'cone') {
                return { tipo: 'cone', dados: { origemX: inicio.x, origemY: inicio.y, alvoX: atual.x, alvoY: atual.y } };
            }

            if (this.desenhoFerramenta === 'circulo') {
                return { tipo: 'circulo', dados: { origemX: inicio.x, origemY: inicio.y, raio: Math.hypot(atual.x - inicio.x, atual.y - inicio.y) } };
            }

            return null;
        },

        // Verdadeiro se o CÍRCULO do token (centro + raio, ver
        // raioToken()) toca QUALQUER desenho ativo -- o em andamento
        // localmente (antes de salvar) OU algum já persistido/transmitido
        // (desenhosLiteral, injetado igual paredesJson). Usado no :class
        // de cada token pra destacar quem foi atingido.
        tokenDestacado(tokenId, tokenX, tokenY, tokenTamanho, desenhosLiteral) {
            const raio = this.raioToken(tokenTamanho);
            const emAndamento = this.montarDesenhoEmAndamento();
            if (emAndamento && this.tokenAtingido(emAndamento, tokenX, tokenY, raio)) return true;

            return (desenhosLiteral || []).some(d => this.tokenAtingido(d, tokenX, tokenY, raio));
        },

        estiloDesenhoLinha(x1, y1, x2, y2, largura) {
            const escala = this.escalaAtual();
            const p1 = this.pontoTelaParede(x1, y1);
            const p2 = this.pontoTelaParede(x2, y2);

            const dx = p2.x - p1.x;
            const dy = p2.y - p1.y;
            const comprimento = Math.sqrt(dx * dx + dy * dy);
            const angulo = Math.atan2(dy, dx) * (180 / Math.PI);
            const espessura = largura * escala;

            return `left: ${p1.x}px; top: ${p1.y - espessura / 2}px; width: ${comprimento}px; height: ${espessura}px; transform: rotate(${angulo}deg);`;
        },

        estiloDesenhoCirculo(origemX, origemY, raio) {
            const escala = this.escalaAtual();
            const centro = this.pontoTelaParede(origemX, origemY);
            const diametro = raio * 2 * escala;

            return `left: ${centro.x - diametro / 2}px; top: ${centro.y - diametro / 2}px; width: ${diametro}px; height: ${diametro}px;`;
        },

        // Os 3 vértices (em pixel de tela) do triângulo do cone -- origem +
        // as duas bordas a ±metadeAnguloCone() na distância do arraste --
        // prontos pra virar points= de um <svg><polygon>.
        pontosDesenhoCone(origemX, origemY, alvoX, alvoY) {
            const ANGULO_METADE = this.metadeAnguloCone();
            const origem = this.pontoTelaParede(origemX, origemY);
            const alvo = this.pontoTelaParede(alvoX, alvoY);

            const dx = alvo.x - origem.x;
            const dy = alvo.y - origem.y;
            const comprimento = Math.sqrt(dx * dx + dy * dy);
            const anguloBase = Math.atan2(dy, dx);

            const p1x = origem.x + comprimento * Math.cos(anguloBase - ANGULO_METADE);
            const p1y = origem.y + comprimento * Math.sin(anguloBase - ANGULO_METADE);
            const p2x = origem.x + comprimento * Math.cos(anguloBase + ANGULO_METADE);
            const p2y = origem.y + comprimento * Math.sin(anguloBase + ANGULO_METADE);

            return `${origem.x},${origem.y} ${p1x},${p1y} ${p2x},${p2y}`;
        },

        pontosTelaLivre(pontos) {
            return (pontos || []).map(p => {
                const tela = this.pontoTelaParede(p.x, p.y);
                return `${tela.x},${tela.y}`;
            }).join(' ');
        },

        // Régua (linha/cone/círculo) mede de CENTRO DE CÉLULA a CENTRO DE
        // CÉLULA, não do pixel cru onde o mouse está -- sem isso, a
        // distância (e o rótulo 'N quadrados' mostrado) fica com ruído de
        // fração de célula dependendo de onde exatamente dentro da
        // célula o cursor pousou (ex: 4.87 quadrados num arraste que
        // visualmente cobre 5 células certinhas). 'livre' e 'borracha'
        // continuam em pixel cru de propósito -- são anotação livre e
        // apagador, não medição, encaixar na grade travaria o desenho.
        // Sem grade (sem_grid) também fica cru -- não existe célula
        // nenhuma pra encaixar.
        pontoReguaEncaixado(mundo, ferramenta) {
            if (ferramenta === 'livre' || ferramenta === 'borracha' || this.desenhoGridTipo === 'sem_grid') {
                return mundo;
            }

            return this.calcularCelula(mundo.x, mundo.y, this.desenhoGridTipo, 1);
        },

        iniciarDesenhoForma(event, ferramenta, tokensSnapshot, desenhosSnapshot, gridTipo) {
            event.preventDefault();
            this.desenhandoForma = true;
            this.desenhoFerramenta = ferramenta;
            this.desenhoGridTipo = gridTipo;
            this.desenhoTokensSnapshot = tokensSnapshot || [];
            this.desenhoDesenhosSnapshot = desenhosSnapshot || [];

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const mundo = this.telaParaMundo(clientX, clientY);
            const encaixado = this.pontoReguaEncaixado(mundo, ferramenta);

            this.desenhoInicio = { x: encaixado.x, y: encaixado.y };
            this.desenhoAtual = this.desenhoInicio;
            this.desenhoPontosLivres = [this.desenhoInicio];

            if (ferramenta === 'borracha') {
                this.tentarApagarEm(mundo.x, mundo.y);
            }
        },

        atualizarDesenhoForma(event) {
            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const mundo = this.telaParaMundo(clientX, clientY);
            const encaixado = this.pontoReguaEncaixado(mundo, this.desenhoFerramenta);

            this.desenhoAtual = { x: encaixado.x, y: encaixado.y };

            if (this.desenhoFerramenta === 'livre') {
                const ultimo = this.desenhoPontosLivres[this.desenhoPontosLivres.length - 1];
                // só empilha se moveu mais que uma fração de célula, senão
                // vira um array gigante sem ganho visual nenhum.
                if (!ultimo || Math.hypot(mundo.x - ultimo.x, mundo.y - ultimo.y) > 0.15) {
                    this.desenhoPontosLivres.push(this.desenhoAtual);
                }
            } else if (this.desenhoFerramenta === 'borracha') {
                this.tentarApagarEm(mundo.x, mundo.y);
            }
        },

        // Ferramenta Borracha -- em vez de apagar ponto a ponto dentro de
        // um traço (exigiria recortar/dividir o array de pontos salvo em
        // 'dados', bem mais complexo), apaga o traço 'livre' INTEIRO que o
        // cursor tocar, igual um clique automático no botão de remover, só que
        // arrastando por cima em vez de precisar acertar um botão pequeno.
        // Só tenta apagar o que o usuário TEM PERMISSÃO de apagar (dono do
        // traço ou mestre) -- checar isso aqui evita disparar um monte de
        // removerDesenho() fadados a serem rejeitados (403) só porque o
        // cursor passou por cima do traço de outra pessoa durante o
        // arrastão.
        tentarApagarEm(x, y) {
            const RAIO_BORRACHA = 0.35; // unidades de mundo
            const restantes = [];

            for (const d of this.desenhoDesenhosSnapshot) {
                const podeApagar = this.souMestre || d.autorUserId === this.meuUserId;
                const pontos = (d.dados && d.dados.pontos) || [];
                let tocou = false;

                if (podeApagar) {
                    for (let i = 0; i < pontos.length - 1; i++) {
                        if (this.distanciaPontoSegmento(x, y, pontos[i].x, pontos[i].y, pontos[i + 1].x, pontos[i + 1].y) <= RAIO_BORRACHA) {
                            tocou = true;
                            break;
                        }
                    }
                    if (!tocou && pontos.length === 1 && Math.hypot(pontos[0].x - x, pontos[0].y - y) <= RAIO_BORRACHA) {
                        tocou = true;
                    }
                }

                if (tocou) {
                    $wire.call('removerDesenho', d.id);
                } else {
                    restantes.push(d);
                }
            }

            this.desenhoDesenhosSnapshot = restantes;
        },

        finalizarDesenhoForma() {
            const ferramenta = this.desenhoFerramenta;
            const inicio = this.desenhoInicio;
            const atual = this.desenhoAtual;
            const pontosLivres = this.desenhoPontosLivres;
            const persistente = this.desenhoPersistente;

            this.desenhandoForma = false;
            this.desenhoInicio = null;
            this.desenhoAtual = null;
            this.desenhoPontosLivres = [];

            if (!inicio || !atual || !ferramenta) return;

            let dados = null;

            if (ferramenta === 'linha' && (inicio.x !== atual.x || inicio.y !== atual.y)) {
                dados = { x1: inicio.x, y1: inicio.y, x2: atual.x, y2: atual.y, largura: 0.2 };
            } else if (ferramenta === 'cone' && (inicio.x !== atual.x || inicio.y !== atual.y)) {
                dados = { origemX: inicio.x, origemY: inicio.y, alvoX: atual.x, alvoY: atual.y };
            } else if (ferramenta === 'circulo') {
                const raio = Math.hypot(atual.x - inicio.x, atual.y - inicio.y);
                if (raio >= 0.1) dados = { origemX: inicio.x, origemY: inicio.y, raio };
            } else if (ferramenta === 'livre' && pontosLivres.length >= 2) {
                dados = { pontos: pontosLivres };
            }

            if (!dados) return;

            // some sozinho (!persistente): o PRÓPRIO navegador de quem
            // desenhou agenda a remoção de verdade (apaga do banco +
            // avisa todo mundo) depois de alguns segundos -- não tem
            // worker de fila nesse projeto pra fazer isso no servidor (ver
            // docs/decisoes-estruturais.md).
            $wire.call('criarDesenho', ferramenta, dados, persistente).then((novoId) => {
                if (!persistente && novoId) {
                    setTimeout(() => $wire.call('removerDesenho', novoId), 5000);
                }
            });
        },

        {{--
            Agrupado num único requestAnimationFrame por quadro, não
            aplicado direto a cada chamada -- rolar a rodinha do mouse
            (ou um trackpad, que dispara MUITO mais eventos por segundo
            que uma rodinha física) chama isso várias vezes antes do
            navegador conseguir repintar uma vez sequer. Cada mudança de
            zoom força o navegador a REESCALAR de novo o SVG da grade
            hexagonal (background-size muda, não é um transform barato
            tipo scale()) -- se os eventos chegam mais rápido do que o
            navegador consegue repintar, ele fica "atrasado", mostrando
            por um instante a grade ainda no tamanho ANTERIOR (padrão
            visualmente errado, "quebrado" -- bug reportado pelo
            usuário). Juntar tudo num só requestAnimationFrame por
            quadro (igual um scroll handler normal faria) garante no
            máximo 1 atualização de verdade por repintura do navegador,
            nunca mais rápido do que ele consegue acompanhar. Resultado
            final idêntico (mesma soma de deltas, mesmo clamp) -- só
            muda a FREQUÊNCIA de quando o `zoom` realmente muda.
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

        // pixel de tela (relativo ao viewport) -> coordenada de mundo
        telaParaMundo(clientX, clientY) {
            const rect = this.$refs.viewport.getBoundingClientRect();
            const escala = this.escalaAtual();

            return {
                x: this.camX + (clientX - rect.left - rect.width / 2) / escala,
                y: this.camY + (clientY - rect.top - rect.height / 2) / escala,
            };
        },

        mover(event) {
            // rastreia o mouse mesmo sem nenhum botão pressionado, só pra
            // desenhar a prévia fantasma da estrutura armada seguindo o
            // cursor -- não retorna cedo, então o resto da função continua
            // funcionando normalmente se outra coisa também estiver ativa.
            if (this.estruturaArmada !== null) {
                const clientX = event.touches ? event.touches[0].clientX : event.clientX;
                const clientY = event.touches ? event.touches[0].clientY : event.clientY;
                this.estruturaHoverMundo = this.telaParaMundo(clientX, clientY);
            }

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

            if (this.desenhandoForma) {
                this.atualizarDesenhoForma(event);
                return;
            }

            if (this.retanguloFogAtivo) {
                this.atualizarRetanguloFog(event);
                return;
            }

            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;

            if (this.arrastandoCamera) {
                const escala = this.escalaAtual();
                this.camX = this.panInicio.camX - (clientX - this.panInicio.x) / escala;
                this.camY = this.panInicio.camY - (clientY - this.panInicio.y) / escala;

                return;
            }

            if (this.arrastando === null) return;

            if (this.arrasteInicio && !this.arrasteMoveu) {
                const dx = clientX - this.arrasteInicio.x;
                const dy = clientY - this.arrasteInicio.y;
                if (Math.sqrt(dx * dx + dy * dy) > 4) this.arrasteMoveu = true;
            }

            this.posicoesLocais[this.arrastando] = this.telaParaMundo(clientX, clientY);
        },

        // Mesma matemática de app/Models/MesaVirtual.php (celulaMaisProxima) --
        // duplicada aqui só pra dar feedback visual instantâneo ao soltar, sem
        // esperar o round-trip do Livewire. O servidor sempre recalcula e é
        // quem manda de verdade; isso aqui é só pra tela não ficar esperando
        // a rede pra mostrar o token encaixado.
        calcularCelula(x, y, tipo, tamanho) {
            if (tipo === 'quadrado') {
                // par (2x2, 4x4) encaixa numa interseção da grade -- não tem
                // uma célula central pra ancorar; ímpar (1x1, 3x3) encaixa
                // no centro de uma célula normalmente. NUNCA usar aspas
                // duplas aqui dentro (nem em comentário) -- esse bloco
                // inteiro vive dentro do atributo x-data, delimitado por
                // aspas duplas; uma aspa dupla litereal aqui fecha o
                // atributo no meio e quebra a página inteira.
                if (tamanho % 2 === 0) {
                    return { x: Math.round(x), y: Math.round(y) };
                }

                return { x: Math.floor(x) + 0.5, y: Math.floor(y) + 0.5 };
            }

            if (tipo === 'hexagonal') {
                const ESPACAMENTO = 0.8660254037844386;
                const ALTURA = 1.1547005383792517;

                const row = Math.round(y / ESPACAMENTO - 0.5);
                const offset = (row % 2 !== 0) ? 0.5 : 0;
                const col = Math.round(x - offset - 0.5);

                return { x: col + 0.5 + offset, y: row * ESPACAMENTO + (ALTURA / 2) };
            }

            return { x, y };
        },

        soltar(gridTipo) {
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

            if (this.desenhandoForma) {
                this.finalizarDesenhoForma();
                return;
            }

            if (this.retanguloFogAtivo) {
                this.finalizarRetanguloFog();
                return;
            }

            this.arrastandoCamera = false;

            if (this.arrastando === null) return;

            const id = this.arrastando;
            const pos = this.posicoesLocais[id];
            const moveu = this.arrasteMoveu;
            this.arrastando = null;
            this.arrasteMoveu = false;

            // Soltou sem arrastar de verdade (só um clique) -- abre o painel
            // do token em vez de tentar mover ele.
            if (!moveu) {
                delete this.posicoesLocais[id];
                $wire.abrirToken(id);
                return;
            }

            if (!pos) return;

            // Encaixa na célula na hora (cálculo local, instantâneo) -- o
            // servidor confirma a mesma posição logo em seguida; só limpa o
            // override local depois da resposta, pra não ter um flash caso
            // o cálculo do servidor divirja por algum motivo.
            const celula = this.calcularCelula(pos.x, pos.y, gridTipo, this.arrastandoTamanho);
            this.posicoesLocais[id] = celula;

            $wire.moverToken(id, pos.x, pos.y).then(() => {
                delete this.posicoesLocais[id];
            });
        },

        estiloToken(id, worldX, worldY, cor, multiplicador, imagemUrl) {
            const pos = this.posicoesLocais[id] || { x: worldX, y: worldY };
            const escala = this.escalaAtual();
            const screenX = (pos.x - this.camX) * escala;
            const screenY = (pos.y - this.camY) * escala;
            // multiplicador é o tamanho de criatura (1=normal, 2=grande,
            // 3=enorme, 4=descomunal) -- o limite de 14-80 é só pra base de
            // 1 célula; criaturas maiores crescem proporcionalmente a partir
            // dela, sem esse teto.
            const base = Math.max(14, Math.min(80, escala * 0.7));
            const tamanho = base * multiplicador;

            let estilo = `left: calc(50% + ${screenX}px); top: calc(50% + ${screenY}px); width: ${tamanho}px; height: ${tamanho}px;`;

            estilo += imagemUrl
                ? ` background-image: url('${imagemUrl}'); background-size: cover; background-position: center;`
                : ` background-color: ${cor};`;

            return estilo;
        },

        // Lista FAIXAS horizontais (1 célula de altura, várias de largura)
        // dentro do viewport atual que estão ocultas -- usado pra desenhar a
        // névoa por cima delas. reveladas vem como argumento (lista de
        // 'x_y') pelo mesmo motivo do estiloFundo(): o Livewire precisa ver
        // o texto da expressão mudar pra saber que precisa reavaliar.
        //
        // Por que faixa, não célula por célula (era assim antes): dar zoom
        // out no mínimo (0.2, ver ajustarZoom()) com o tabuleiro no
        // max-w-5xl (1024px) precisa cobrir uns 80x80 = 6400 células. Uma
        // <div> por célula oculta nesse tamanho todo -- e recalculado a
        // cada pixel de mouse enquanto arrasta a câmera, porque camX/camY
        // mudam a cada frame -- travava o navegador (o sintoma era 'mexer a
        // câmera com zoom bem aberto fica lento'). Como célula oculta quase
        // sempre aparece em sequência (tudo que o mestre não revelou ainda
        // é uma área contígua, não intercalada com reveladas), fundir cada
        // sequência horizontal de células ocultas numa faixa só derruba a
        // quantidade de <div> de centenas/milhares pra poucas dezenas no
        // caso comum (mapa com pouca coisa revelada) -- mesmo resultado
        // visual, muito menos trabalho de DOM a cada frame do arraste.
        celulasFogOcultas(reveladas, gridTipo) {
            const jaReveladas = new Set(reveladas);
            const escala = this.escalaAtual();
            if (!escala) return [];

            const minX = Math.floor(this.camX - (this.viewportW / 2) / escala) - 1;
            const maxX = Math.ceil(this.camX + (this.viewportW / 2) / escala) + 1;
            const minY = Math.floor(this.camY - (this.viewportH / 2) / escala) - 1;
            const maxY = Math.ceil(this.camY + (this.viewportH / 2) / escala) + 1;

            // Grade hexagonal: mesma ideia de fusão da grade quadrada
            // (comentário abaixo) -- cada sequência CONTÍGUA de colunas
            // ocultas na mesma linha vira 1 faixa só, desenhada por
            // estiloFaixaHexFundida() como um contorno zigue-zague de N
            // hexágonos grudados, em vez de 1 <div> por célula. Isso
            // usava 1 <div> por célula até esta correção -- aceitável só
            // em mapas pequenos, mas travava de verdade com zoom bem
            // aberto (usuário reportou), a mesma explosão de milhares de
            // elementos que motivou a fusão da grade quadrada.
            if (gridTipo === 'hexagonal') {
                const ESPACAMENTO = 0.8660254037844386;
                const linhaMin = Math.floor(minY / ESPACAMENTO) - 1;
                const linhaMax = Math.ceil(maxY / ESPACAMENTO) + 1;
                const faixas = [];

                for (let row = linhaMin; row <= linhaMax; row++) {
                    const offset = (row % 2 !== 0) ? 0.5 : 0;
                    const colMin = Math.floor(minX - offset) - 1;
                    const colMax = Math.ceil(maxX - offset) + 1;
                    let inicioCol = null;

                    // colMax + 1 de propósito -- uma volta extra além do
                    // fim pra fechar uma faixa que estivesse aberta bem
                    // na última coluna da linha (mesmo truque do ramo
                    // quadrado logo abaixo).
                    for (let col = colMin; col <= colMax + 1; col++) {
                        const oculta = col <= colMax && !jaReveladas.has(col + '_' + row);

                        if (oculta && inicioCol === null) {
                            inicioCol = col;
                        } else if (!oculta && inicioCol !== null) {
                            faixas.push({ x: inicioCol, y: row, largura: col - inicioCol });
                            inicioCol = null;
                        }
                    }
                }

                return faixas;
            }

            // Lista FAIXAS horizontais (1 célula de altura, várias de
            // largura) dentro do viewport atual que estão ocultas -- usado
            // pra desenhar a névoa por cima delas. reveladas vem como
            // argumento (lista de 'x_y') pelo mesmo motivo do
            // estiloFundo(): o Livewire precisa ver o texto da expressão
            // mudar pra saber que precisa reavaliar.
            //
            // Por que faixa, não célula por célula (era assim antes): dar
            // zoom out no mínimo (0.2, ver ajustarZoom()) com o tabuleiro no
            // max-w-5xl (1024px) precisa cobrir uns 80x80 = 6400 células.
            // Uma <div> por célula oculta nesse tamanho todo -- e
            // recalculado a cada pixel de mouse enquanto arrasta a câmera,
            // porque camX/camY mudam a cada frame -- travava o navegador (o
            // sintoma era 'mexer a câmera com zoom bem aberto fica lento').
            // Como célula oculta quase sempre aparece em sequência (tudo
            // que o mestre não revelou ainda é uma área contígua, não
            // intercalada com reveladas), fundir cada sequência horizontal
            // de células ocultas numa faixa só derruba a quantidade de
            // <div> de centenas/milhares pra poucas dezenas no caso comum
            // (mapa com pouca coisa revelada) -- mesmo resultado visual,
            // muito menos trabalho de DOM a cada frame do arraste.
            const faixas = [];

            for (let y = minY; y <= maxY; y++) {
                let inicioX = null;

                // maxX + 1 de propósito -- uma volta extra além do fim pra
                // fechar (empurrar pra 'faixas') uma faixa que estivesse
                // aberta bem na última célula da linha.
                for (let x = minX; x <= maxX + 1; x++) {
                    const oculta = x <= maxX && !jaReveladas.has(x + '_' + y);

                    if (oculta && inicioX === null) {
                        inicioX = x;
                    } else if (!oculta && inicioX !== null) {
                        faixas.push({ x: inicioX, y, largura: x - inicioX });
                        inicioX = null;
                    }
                }
            }

            return faixas;
        },

        // Posição/tamanho/clip-path de uma célula hexagonal de névoa/seleção
        // -- só preenchimento (fill via classe Tailwind de quem chama), sem
        // contorno colorido próprio: decisão do usuário, depois que o bug
        // de verdade (a grade de FUNDO distorcida, não a névoa) foi
        // corrigido -- ver docs/decisoes-estruturais.md. As linhas douradas
        // da própria grade (agora certas) já mostram o contorno da célula
        // por baixo do preenchimento translúcido, sem precisar de mais
        // nada. (Chegou a usar <svg><polygon fill=... stroke=...> pra ter
        // um contorno colorido próprio quando a grade de fundo ainda
        // parecia quebrada -- revertido pra clip-path simples aqui, ver
        // histórico no docs.)
        estiloCelulaHexPos(celX, celY) {
            const escala = this.escalaAtual();
            const centro = this.hexIndiceParaMundo(celX, celY);
            const screenX = (centro.x - this.camX) * escala;
            const screenY = (centro.y - this.camY) * escala;
            const alturaHex = Math.round(escala * 1.1547005383792517);
            const clipPath = 'clip-path: polygon(50% 0%, 100% 25%, 100% 75%, 50% 100%, 0% 75%, 0% 25%);';

            return `left: calc(50% + ${screenX}px); top: calc(50% + ${screenY}px); width: ${escala}px; height: ${alturaHex}px; ${clipPath}`;
        },

        estiloCelulaFog(celX, celY, gridTipo) {
            if (gridTipo === 'hexagonal') {
                return this.estiloCelulaHexPos(celX, celY);
            }

            const escala = this.escalaAtual();
            const screenX = (celX + 0.5 - this.camX) * escala;
            const screenY = (celY + 0.5 - this.camY) * escala;

            return `left: calc(50% + ${screenX}px); top: calc(50% + ${screenY}px); width: ${escala + 1}px; height: ${escala + 1}px;`;
        },

        // Contorno de N hexágonos pointy-top grudados na MESMA linha
        // (ver celulasFogOcultas(), ramo hexagonal) fundidos num polígono
        // só -- zigue-zague no topo e na base (cada hexágono contribui seu
        // vértice de topo + superior-direito, que é o MESMO ponto que o
        // superior-esquerdo do próximo -- hexágonos grudados na mesma
        // linha compartilham vértice exato onde se tocam) e ponta reta
        // vertical nas duas extremidades. Generaliza a fórmula de 6
        // vértices de 1 hexágono só (estiloCelulaHexPos) -- com largura=1
        // degenera exatamente nos mesmos 6 pontos, na mesma ordem.
        estiloFaixaHexFundida(colInicio, largura, row) {
            const ESPACAMENTO = 0.8660254037844386;
            const ALTURA = 1.1547005383792517;
            const offset = (row % 2 !== 0) ? 0.5 : 0;
            const cy = row * ESPACAMENTO + (ALTURA / 2);
            const centroX = (col) => col + 0.5 + offset;

            const pontosMundo = [];

            // topo, da esquerda pra direita: vértice de topo + superior-
            // direito de cada hexágono (o superior-direito de um já é o
            // superior-esquerdo do próximo, não precisa repetir).
            for (let i = 0; i < largura; i++) {
                const cx = centroX(colInicio + i);
                pontosMundo.push([cx, cy - ALTURA / 2]);
                pontosMundo.push([cx + 0.5, cy - ALTURA / 4]);
            }

            // ponta direita: desce até o vértice inferior-direito e o de
            // baixo do último hexágono da faixa.
            const cxUltimo = centroX(colInicio + largura - 1);
            pontosMundo.push([cxUltimo + 0.5, cy + ALTURA / 4]);
            pontosMundo.push([cxUltimo, cy + ALTURA / 2]);

            // base, da direita pra esquerda (mesmo raciocínio do topo,
            // espelhado): vértice inferior-esquerdo de cada hexágono
            // (que já é o inferior-direito do anterior) + vértice de
            // baixo do anterior.
            for (let i = largura - 1; i >= 0; i--) {
                const cx = centroX(colInicio + i);
                pontosMundo.push([cx - 0.5, cy + ALTURA / 4]);
                if (i > 0) {
                    pontosMundo.push([centroX(colInicio + i - 1), cy + ALTURA / 2]);
                }
            }

            // ponta esquerda: fecha com o vértice superior-esquerdo do
            // primeiro hexágono, voltando pro vértice de topo inicial.
            pontosMundo.push([centroX(colInicio) - 0.5, cy - ALTURA / 4]);

            const escala = this.escalaAtual();
            const pontosTela = pontosMundo.map(([x, y]) => ({
                x: (x - this.camX) * escala,
                y: (y - this.camY) * escala,
            }));

            const minX = Math.min(...pontosTela.map((p) => p.x));
            const maxX = Math.max(...pontosTela.map((p) => p.x));
            const minY = Math.min(...pontosTela.map((p) => p.y));
            const maxY = Math.max(...pontosTela.map((p) => p.y));
            const centroTelaX = (minX + maxX) / 2;
            const centroTelaY = (minY + maxY) / 2;

            const clipPath = pontosTela.map((p) => `${p.x - minX}px ${p.y - minY}px`).join(', ');

            return `left: calc(50% + ${centroTelaX}px); top: calc(50% + ${centroTelaY}px); width: ${maxX - minX}px; height: ${maxY - minY}px; clip-path: polygon(${clipPath});`;
        },

        // mesma ideia de estiloCelulaFog(), só que pra uma FAIXA de 'largura'
        // células de largura por 1 de altura (ver celulasFogOcultas()) --
        // usado só pra névoa oculta, nunca pro destaque de seleção (que
        // continua célula a célula, um retângulo por vez, ver
        // estiloCelulaFog() acima).
        estiloFaixaFog(faixa, gridTipo) {
            if (gridTipo === 'hexagonal') {
                return this.estiloFaixaHexFundida(faixa.x, faixa.largura, faixa.y);
            }

            const escala = this.escalaAtual();
            const screenX = (faixa.x + faixa.largura / 2 - this.camX) * escala;
            const screenY = (faixa.y + 0.5 - this.camY) * escala;

            return `left: calc(50% + ${screenX}px); top: calc(50% + ${screenY}px); width: ${faixa.largura * escala + 1}px; height: ${escala + 1}px;`;
        },

        // true quando uma célula marcada pelo pincel 'selecionar' já está
        // oculta pela névoa agora -- usado só pra trocar a cor do destaque
        // de seleção (ver o x-for de celulasSelecionadas no template), pra
        // ficar visualmente óbvio que aquela parte da sala escolhida já
        // está escondida dos jogadores, sem precisar abrir o pincel
        // 'ocultar' pra descobrir.
        celulaSelecaoJaOculta(celX, celY, reveladas) {
            return ! reveladas.includes(celX + '_' + celY);
        },

        hexSvgDataUri() {
            // Alto contraste (ver resources/css/app.css) precisa de um SVG
            // DIFERENTE -- linha bem mais grossa e 100% opaca em vez de
            // 40%, senão a grade continuaria some de vista em cima de uma
            // imagem de mapa clara, justamente o cenário mais comum numa
            // apresentação em projetor. Cacheia por VARIANTE (normal vs
            // alto contraste), não só uma vez -- o modo pode ser ligado/
            // desligado em runtime (botão na sidebar) sem recarregar a
            // página, e o cache antigo não pode vazar pra variante errada.
            const altoContraste = this.altoContraste;
            if (this._hexSvgCache && this._hexSvgCacheAC === altoContraste) return this._hexSvgCache;

            // aspas simples de propósito -- este código inteiro vive dentro
            // de um atributo x-data delimitado por aspas DUPLAS; uma aspa
            // dupla aqui (mesmo escapada com \, que o HTML não entende)
            // fecharia o atributo no meio e quebraria a página inteira.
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

        {{--
            Grade (linhas da célula) -- OVERLAY PRÓPRIO, separado da cor
            de fundo do viewport (que agora é só a classe bg-[#0d0d14]
            direto no elemento). Antes a grade vivia junto com a imagem
            do mapa no MESMO background-image do viewport -- e o
            background de um elemento SEMPRE pinta atrás de QUALQUER
            filho dele (a imagem é um <img>, um filho), não importa
            z-index nenhum. Com uma imagem de fundo, a grade ficava
            escondida atrás dela sempre. Pedido do usuário: em grid
            quadrado/hexagonal, as linhas precisam aparecer POR CIMA da
            imagem -- por isso virou uma <div> cobrindo o viewport
            inteiro (z-[1], acima da imagem que é z-[0]), com só o
            padrão de linha, sem cor de fundo (deixa a imagem embaixo
            aparecer nos espaços vazios entre as linhas).
        --}}
        estiloGradeOverlay(gridTipo) {
            const escala = this.escalaAtual();

            // calc(50% + Npx), não offset em pixel puro -- mesmo motivo
            // de estiloCelulaFog()/estiloToken() (ver comentário grande
            // em estiloImagemFundo() abaixo): sempre certo mesmo se o
            // viewport mudar de tamanho sem a câmera/zoom mudar.
            const offsetX = -this.camX * escala;
            const offsetY = -this.camY * escala;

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
                posicoes.push(
                    `calc(50% + ${escala / 2 + offsetX}px) calc(50% + ${escala / 2 + offsetY}px)`,
                    `calc(50% + ${escala / 2 + offsetX}px) calc(50% + ${escala / 2 + offsetY}px)`
                );
            } else if (gridTipo === 'hexagonal') {
                // O svg de hexSvgDataUri() é 64 de largura por 110.851 de
                // altura -- NÃO é a altura de 1 hexágono (que seria
                // 64*ALTURA_HEX=73.9), é a altura de 1 LADRILHO inteiro,
                // feito de propósito com 1.5 hexágono de altura (hexágono
                // principal + metade de cima e de baixo de outros 2) pra
                // fechar sem costura ao repetir -- 2 linhas de hexágono
                // (2*ESPACAMENTO_LINHA_HEX) = 1.5 hexágono de altura
                // (1.5*ALTURA_HEX) = raiz de 3 vezes a largura, não
                // ALTURA_HEX vezes. Usar ALTURA_HEX aqui (bug real, achado
                // com um print do usuário mostrando os hexágonos quebrados)
                // espremia o ladrilho INTEIRO -- fundo e padrão junto --
                // pra 2/3 da altura certa: o CSS background-size estica a
                // imagem INTEIRA (declarada como 64x110.851) pra caber na
                // caixa pedida, então pedir uma caixa com a proporção
                // errada distorce tudo dentro dela, não só arredonda mal --
                // por isso o padrão saía com hexágonos claramente errados,
                // não só levemente tortos.
                //
                // Continua arredondando pra inteiro, mesmo motivo de
                // escalaAtual() -- senão as linhas acumulam erro de
                // arredondamento a cada repetição vertical do padrão.
                const alturaTile = Math.round(escala * 1.7320508075688772);
                camadas.push(`url(&quot;${this.hexSvgDataUri()}&quot;)`);
                tamanhos.push(`${escala}px ${alturaTile}px`);
                // metade da ALTURA do tile aqui (não escala/2) -- o tile
                // hexagonal não é quadrado, então a compensação em Y tem
                // que usar a dimensão real dele nesse eixo.
                posicoes.push(`calc(50% + ${escala / 2 + offsetX}px) calc(50% + ${alturaTile / 2 + offsetY}px)`);
            }

            if (!camadas.length) return 'display: none;';

            return `background-image: ${camadas.join(', ')}; background-size: ${tamanhos.join(', ')}; background-position: ${posicoes.join(', ')};`;
        },

        {{--
            Imagem do mapa -- <img> próprio (não background-image), pra
            poder ter largura/altura explícitos e aparecer em VÁRIAS
            células de uma vez, em vez do truque de tile repetido de 1
            célula só que o fundo usava antes (ver docs/decisoes-
            estruturais.md, 2026-10-30). fundoLargura/fundoAltura são o
            tamanho da imagem em unidade de MUNDO (célula, não pixel) --
            o que as alças/roda do mouse mexem direto (ver
            atualizarRedimensionarFundo()/ajustarEscalaFundo() abaixo).
            fundoOffsetX/Y são o deslocamento da imagem em unidade de
            mundo, igual camX/camY da câmera, só que independente dela --
            onde o canto superior-esquerdo da imagem cai no mundo.

            calc(50% + Npx) pro left/top, mesmo motivo de estiloToken()/
            estiloCelulaFog(): sempre correto mesmo se o viewport mudar
            de tamanho sem a câmera/zoom mudar (abrir o painel de
            detalhes do token faz isso).
        --}}
        estiloImagemFundo(temImagem) {
            if (!temImagem) return 'display: none;';

            const escala = this.escalaAtual();
            const largura = this.fundoLargura * escala;
            const altura = this.fundoAltura * escala;

            const screenX = (this.fundoOffsetX - this.camX) * escala;
            const screenY = (this.fundoOffsetY - this.camY) * escala;

            return `left: calc(50% + ${screenX}px); top: calc(50% + ${screenY}px); width: ${largura}px; height: ${altura}px;`;
        },

        // scroll pra redimensionar a imagem (mantendo a proporção -- pra
        // esticar só largura ou só altura, ver as alças de borda em
        // atualizarRedimensionarFundo()), só enquanto Ajustar posição/
        // tamanho está ativo -- direcao positivo (equivalente a rolar
        // pra cima, mesmo sentido do zoom da câmera) deixa a imagem
        // MAIOR: fundoLargura/fundoAltura (unidade de mundo) crescem
        // direto, ao contrário da conta antiga baseada em pixel da
        // imagem por célula (menor = maior) -- mais simples de entender
        // e de combinar com o redimensionar pelas alças, que já mexe
        // direto nesses dois números.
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
            Alças de redimensionar -- 4 cantos (nw/ne/sw/se, mantêm a
            PROPORÇÃO, ancorados no canto OPOSTO) e 4 bordas do meio
            (n/s/e/w, esticam SÓ um eixo, ancoradas na borda OPOSTA).
            Mesmo padrão universal de redimensionar caixa de imagem
            (PowerPoint/Figma/editor de foto qualquer) -- pedido
            explícito do usuário em vez de só a rolagem do mouse (que
            continua funcionando, redimensiona uniforme).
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

            // canto -- mantém proporção: usa o eixo com maior
            // deslocamento PROPORCIONAL (em relação ao próprio tamanho
            // atual) pra decidir o fator, mais natural que travar só em
            // X ou só em Y quando o arraste não é perfeitamente
            // diagonal.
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

        // posição (centralizada) de uma alça no retângulo ATUAL da
        // imagem -- 'ponto' é 'n'/'s'/'e'/'w' (meio de uma borda) ou
        // 'nw'/'ne'/'sw'/'se' (canto). Reaproveita pontoTelaParede() só
        // pela conta de mundo -> tela, nada a ver com parede em si --
        // ela já devolve o pixel ABSOLUTO (viewportW/2 embutido, mesmo
        // valor que estiloPontoParede() usa direto em left:/top:, sem
        // calc(50%) nenhum por cima -- somar os dois contava o centro
        // em dobro e jogava a alça pra bem longe do canto de verdade).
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
    x-init="altoContraste = document.documentElement.classList.contains('alto-contraste'); $nextTick(() => { atualizarTamanhoViewport(); iniciarObservadorViewport(); carregarConfigFundoInicial(); })"
    @alto-contraste-mudou.window="altoContraste = $event.detail.ativo"
    @mousemove.window="mover($event)"
    @mouseup.window="soltar('{{ $mesa->grid_tipo }}')"
    @touchmove.window="mover($event)"
    @touchend.window="soltar('{{ $mesa->grid_tipo }}')"
>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded border border-accent/20 bg-ink/60 p-4 backdrop-blur-sm">
        <div class="flex items-center gap-3">
            <h1 class="font-heading text-xl text-parchment">{{ $sessao->nome }}</h1>
            <x-status-badge :status="$sessao->status" />
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($papel === 'mestre')
                @if ($sessao->status === 'preparando')
                    <button type="button" wire:click="iniciarCriacaoToken"
                        class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                        + Token
                    </button>
                    <button type="button" wire:click="abrirParaJogadores"
                        wire:confirm="Abrir essa sessão pros jogadores? Eles vão poder ver e entrar na mesa."
                        class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                        Abrir para Jogadores
                    </button>
                @elseif ($sessao->status === 'aguardando')
                    <button type="button" wire:click="iniciarCriacaoToken"
                        class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                        + Token
                    </button>
                    <button type="button" wire:click="iniciarSessao"
                        class="rounded border border-emerald-600/40 px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-emerald-300 transition-colors hover:bg-emerald-600/10">
                        Iniciar Sessão
                    </button>
                @elseif ($sessao->status === 'em_andamento')
                    <button type="button" wire:click="iniciarCriacaoToken"
                        class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                        + Token
                    </button>
                    <button type="button" wire:click="encerrarSessao"
                        wire:confirm="Encerrar essa sessão?"
                        class="rounded border border-ember/40 px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                        Encerrar Sessão
                    </button>
                @endif
            @else
                @if ($sessao->status === 'aguardando')
                    <span class="text-[.85rem] italic text-parchment/40">Presença confirmada -- aguardando o mestre iniciar.</span>
                @endif
                @if (! $meuTokenExiste)
                    <button type="button" wire:click="adicionarMeuToken"
                        class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                        {{ $minhaFichaVinculada ? '+ Colocar meu personagem na mesa' : '+ Adicionar meu token' }}
                    </button>
                @endif
            @endif
        </div>
    </div>

    {{--
        Barra flutuante enquanto uma estrutura está "armada" (selecionada,
        esperando o clique na mesa pra carimbar) -- x-if porque só faz
        sentido existir no DOM enquanto houver algo armado.
    --}}
    <template x-if="estruturaArmada !== null">
        <div class="mb-4 flex flex-wrap items-center gap-3 rounded border border-accent/40 bg-accent/10 p-3">
            <span class="text-[.82rem] text-accent">Clique na mesa pra carimbar "<span x-text="estruturaArmada?.nome"></span>"</span>
            <button type="button" @click="estruturaArmada = null"
                class="ml-auto rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                Cancelar
            </button>
        </div>
    </template>

    @include('livewire.partials.mesa-combate-hud')

    {{--
        Barra de ícones das ferramentas -- substitui a antiga fileira de
        botões de texto no cabeçalho (ver docs/decisoes-estruturais.md,
        2026-10-09). Fica ao lado do tabuleiro em QUALQUER largura de tela
        (nunca empilha, ao contrário do `lg:flex-row` logo abaixo, que é
        uma divisão DIFERENTE: tabuleiro x painel-direito). Cada botão só
        troca a aparência (ícone + quadrado em vez de texto + pílula) --
        o wire:click/@click e a condição ativo/inativo de cada um
        continuam exatamente os mesmos de antes.

        Zoom/Centralizar viraram o último grupo desta mesma barra (ver
        abaixo, depois do @endif) -- a barrinha de zoom que ficava acima
        do tabuleiro foi embora, então o tabuleiro agora começa no mesmo
        Y que a barra sem precisar de nenhum ajuste de margem (não tem
        mais nada ANTES do tabuleiro na coluna ao lado).

        `relative` aqui de propósito -- é a âncora de posicionamento dos
        10 painéis de ferramenta (Régua/Desenhar/Layout/Token/Iniciativa/
        Histórico/Névoa/Paredes/Carregar Mapa/Estruturas, logo depois do
        fechamento da barra abaixo), que viraram `absolute left-[62px]
        top-0` (flutuantes sobre o canto esquerdo do tabuleiro, em vez de
        empurrar ele pra baixo como antes -- pedido do usuário, ver docs/
        decisoes-estruturais.md, 2026-10-09). `absolute` sempre resolve
        contra o ancestral posicionado mais próximo -- por isso os
        painéis precisaram ser MOVIDOS pra dentro deste wrapper (eram
        irmãos do cabeçalho antes, fora do alcance de qualquer `relative`
        que ficasse só aqui).
    --}}
    <div class="relative flex flex-row items-start gap-3">
        <div class="flex shrink-0 flex-col gap-1.5 rounded border border-accent/20 bg-ink/60 p-1.5 backdrop-blur-sm">
            {{--
                Régua/Desenhar/Histórico -- fora da divisão por papel,
                tanto mestre quanto jogador usam (ver comentário original
                que explicava isso, preservado aqui): Régua/Desenhar são
                @click puro em Alpine (sem estado Livewire, só Alpine
                decide qual ferramenta está ativa); Histórico é
                wire:click de verdade (abre o painel que lê o histórico
                do banco).
            --}}
            <button type="button" @click="desenhoPainelAberto = !desenhoPainelAberto; desenharPainelAberto = false; desenhoFerramenta = null"
                title="Régua"
                :class="desenhoFerramenta && desenhoFerramenta !== 'livre' ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80'"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                    <g transform="rotate(45 8 8)">
                        <rect x="1" y="6" width="14" height="4" rx=".5"/>
                        <path d="M4 6v1.5M7 6v2M10 6v1.5M13 6v2"/>
                    </g>
                </svg>
            </button>

            <button type="button" @click="desenharPainelAberto = !desenharPainelAberto; desenhoPainelAberto = false; desenhoFerramenta = desenharPainelAberto ? 'livre' : null"
                title="Desenhar"
                :class="desenhoFerramenta === 'livre' || desenhoFerramenta === 'borracha' ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80'"
                class="flex h-9 w-9 items-center justify-center rounded border transition-colors">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                    <path d="M3 13l1-3.2L10.5 3.3a1.4 1.4 0 0 1 2 0l.2.2a1.4 1.4 0 0 1 0 2L6.2 12 3 13Z"/>
                    <path d="M9.5 4.3l2.2 2.2"/>
                </svg>
            </button>

            <button type="button" wire:click="iniciarHistoricoRolagens" title="Histórico"
                class="flex h-9 w-9 items-center justify-center rounded border text-[1.05rem] transition-colors {{ $verHistoricoRolagens ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                🎲
            </button>

            @if ($papel === 'mestre')
                <div class="my-0.5 border-t border-white/10"></div>

                <button type="button" wire:click="iniciarEdicaoLayout" @click="cancelarAjusteFundo()" title="Layout"
                    class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $editandoLayout ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                    <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
                        <rect x="1.5" y="1.5" width="13" height="13" rx="1"/><path d="M1.5 6h13M6 6v8.5"/>
                    </svg>
                </button>

                <button type="button" wire:click="iniciarEdicaoIniciativa" title="Iniciativa"
                    class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $editandoIniciativa ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                    <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                        <circle cx="2.2" cy="3.5" r="1" fill="currentColor" stroke="none"/>
                        <circle cx="2.2" cy="8" r="1" fill="currentColor" stroke="none"/>
                        <circle cx="2.2" cy="12.5" r="1" fill="currentColor" stroke="none"/>
                        <path d="M5.5 3.5h8.5M5.5 8h8.5M5.5 12.5h8.5"/>
                    </svg>
                </button>

                {{--
                    Laranja (accent) = painel ABERTO (igual todo resto da
                    barra, consistência pedida pelo usuário -- antes essa
                    cor aqui era "névoa está LIGADA", confundindo com os
                    outros ícones que acendem é só por estar selecionado).
                    O pontinho verde separado ainda mostra "névoa ligada"
                    independente do painel estar aberto ou não -- não
                    perde essa informação, só para de misturar com o
                    estado de seleção.
                --}}
                <button type="button" wire:click="iniciarEdicaoFog" title="Névoa{{ $mesa->fog_ativo ? ' (ligada)' : '' }}"
                    class="relative flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $editandoFog ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                    <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                        <path d="M4.5 11.5h6.8a2.2 2.2 0 0 0 .4-4.37 2.6 2.6 0 0 0-4.86-1.52 2 2 0 0 0-3.24 2.1 2.1 2.1 0 0 0 .86 3.79z"/>
                    </svg>
                    @if ($mesa->fog_ativo)
                        <span class="absolute right-0.5 top-0.5 h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                    @endif
                </button>

                <button type="button" wire:click="iniciarEdicaoParedes" title="Paredes"
                    class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $editandoParedes ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                    <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
                        <rect x="2" y="6" width="5" height="8" rx=".5"/><rect x="9" y="2" width="5" height="12" rx=".5"/>
                    </svg>
                </button>

                <button type="button" wire:click="iniciarCarregarLayoutSalvo" title="Carregar Mapa"
                    class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $carregandoLayoutSalvo ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                    <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
                        <circle cx="7" cy="7" r="5"/><path d="M10.8 10.8L14 14"/>
                    </svg>
                </button>

                <button type="button" wire:click="iniciarPosicionarEstruturas" title="Estruturas"
                    class="flex h-9 w-9 items-center justify-center rounded border transition-colors {{ $posicionandoEstruturas ? 'border-accent/40 bg-accent/10 text-accent/80' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                    <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
                        <rect x="2.5" y="10" width="11" height="3" rx=".5"/>
                        <path d="M5.5 10V7.5h5V10"/>
                        <path d="M6.5 7.5l1-3h1l1 3"/>
                    </svg>
                </button>
            @endif

            {{--
                Zoom/câmera -- igual Régua/Desenhar/Histórico, fora da
                divisão por papel (jogador também precisa dar zoom e
                centralizar). @click puro em Alpine, nenhum estado de
                servidor envolvido (mesmas ajustarZoom()/resetCamera() de
                sempre, só mudaram de lugar -- ver docs/decisoes-
                estruturais.md, 2026-10-09).
            --}}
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
    <div x-show="desenhoPainelAberto" x-cloak
        class="absolute left-[62px] top-0 z-30 flex w-80 max-w-[calc(100vw-5rem)] max-h-full flex-wrap items-center gap-3 overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl">
        <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Régua</span>

        <div class="flex items-center gap-1.5">
            <template x-for="ferramenta in ['linha', 'cone', 'circulo']" :key="ferramenta">
                <button type="button" @click="desenhoFerramenta = (desenhoFerramenta === ferramenta ? null : ferramenta)"
                    :class="desenhoFerramenta === ferramenta ? 'border-accent/50 bg-accent/15 text-accent' : 'border-white/10 text-parchment/50 hover:border-white/20'"
                    class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider capitalize transition-colors"
                    x-text="ferramenta"
                ></button>
            </template>
        </div>

        <div class="flex items-center gap-1.5">
            <button type="button" @click="desenhoPersistente = false"
                :class="!desenhoPersistente ? 'border-emerald-400/50 bg-emerald-400/15 text-emerald-400' : 'border-white/10 text-parchment/50 hover:border-white/20'"
                class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors">
                Some sozinho
            </button>
            <button type="button" @click="desenhoPersistente = true"
                :class="desenhoPersistente ? 'border-lore/50 bg-lore/15 text-lore' : 'border-white/10 text-parchment/50 hover:border-white/20'"
                class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors">
                Manter marcado
            </button>
        </div>

        <p class="text-[.72rem] italic text-parchment/30">Escolha uma forma e arraste na mesa. "Some sozinho" some ~5s depois de soltar; "Manter marcado" fica até alguém apagar.</p>

        <button type="button" @click="desenhoFerramenta = null; desenhoPainelAberto = false"
            class="ml-auto rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
            Fechar
        </button>
    </div>

    <div x-show="desenharPainelAberto" x-cloak
        class="absolute left-[62px] top-0 z-30 flex w-80 max-w-[calc(100vw-5rem)] max-h-full flex-wrap items-center gap-3 overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl">
        <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Desenhar</span>

        <div class="flex items-center gap-1.5">
            <button type="button" @click="desenhoFerramenta = 'livre'"
                :class="desenhoFerramenta === 'livre' ? 'border-accent/50 bg-accent/15 text-accent' : 'border-white/10 text-parchment/50 hover:border-white/20'"
                class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors">
                Pincel
            </button>
            {{--
                Borracha -- apaga o traço 'livre' INTEIRO que o cursor
                tocar ao arrastar (não recorta um pedaço do traço, ver
                tentarApagarEm() no x-data). Substitui o antigo "x pra
                clicar + nome de quem escreveu" que ficava boiando em cima
                de cada traço, a pedido do usuário.
            --}}
            <button type="button" @click="desenhoFerramenta = 'borracha'"
                :class="desenhoFerramenta === 'borracha' ? 'border-ember/50 bg-ember/15 text-ember' : 'border-white/10 text-parchment/50 hover:border-white/20'"
                class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors">
                Borracha
            </button>
        </div>

        <template x-if="desenhoFerramenta !== 'borracha'">
            <div class="flex items-center gap-1.5">
                <button type="button" @click="desenhoPersistente = false"
                    :class="!desenhoPersistente ? 'border-emerald-400/50 bg-emerald-400/15 text-emerald-400' : 'border-white/10 text-parchment/50 hover:border-white/20'"
                    class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors">
                    Some sozinho
                </button>
                <button type="button" @click="desenhoPersistente = true"
                    :class="desenhoPersistente ? 'border-lore/50 bg-lore/15 text-lore' : 'border-white/10 text-parchment/50 hover:border-white/20'"
                    class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors">
                    Manter marcado
                </button>
            </div>
        </template>

        <template x-if="desenhoFerramenta !== 'borracha'">
            <p class="text-[.72rem] italic text-parchment/30">Arraste na mesa pra desenhar livremente, como um pincel -- não conta acerto de token, só marca/aponta algo. "Some sozinho" some ~5s depois de soltar; "Manter marcado" fica até alguém apagar.</p>
        </template>
        <template x-if="desenhoFerramenta === 'borracha'">
            <p class="text-[.72rem] italic text-parchment/30">Arraste por cima de um traço pra apagar -- só apaga traço seu (o mestre apaga qualquer um).</p>
        </template>

        <button type="button" @click="desenhoFerramenta = null; desenharPainelAberto = false"
            class="ml-auto rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
            Fechar
        </button>
    </div>

    @if ($editandoLayout)
        <div class="absolute left-[62px] top-0 z-30 flex w-80 max-w-[calc(100vw-5rem)] max-h-full flex-wrap items-end gap-3 overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl">
            <div>
                <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Layout</label>
                <select wire:model="layoutTipo"
                    class="rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                    <option value="sem_grid" class="bg-ink">Livre (sem grade)</option>
                    <option value="quadrado" class="bg-ink">Quadrado</option>
                    <option value="hexagonal" class="bg-ink">Hexagonal</option>
                </select>
            </div>

            <div>
                <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Largura (opcional)</label>
                <input type="number" wire:model="layoutLargura" min="1" placeholder="sem limite"
                    class="w-32 rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
            </div>
            <div>
                <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Altura (opcional)</label>
                <input type="number" wire:model="layoutAltura" min="1" placeholder="sem limite"
                    class="w-32 rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
            </div>

            <button type="button" wire:click="salvarLayout"
                class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                Salvar
            </button>
            <button type="button" wire:click="cancelarEdicaoLayout" @click="cancelarAjusteFundo()"
                class="rounded border border-white/10 px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/40 transition-colors hover:text-parchment/70">
                Cancelar
            </button>

            @if (!empty($tokensForaDoLimiteIds))
                <div class="w-full rounded border border-ember/40 bg-ember/10 p-3 text-[.82rem] text-parchment/90">
                    <p class="mb-2">
                        <strong>{{ count($tokensForaDoLimiteIds) }}</strong> {{ Str::plural('token', count($tokensForaDoLimiteIds)) }}
                        {{ count($tokensForaDoLimiteIds) === 1 ? 'ficaria' : 'ficariam' }} fora do limite estabelecido.
                        Mova {{ count($tokensForaDoLimiteIds) === 1 ? 'o' : 'os' }} primeiro pra continuar, ou escolha uma opção:
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="dispensarAvisoLimiteTokens"
                            class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/70 transition-colors hover:border-white/20">
                            Mover manualmente
                        </button>
                        <button type="button" wire:click="moverTokensParaBorda"
                            class="rounded border border-accent/40 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-accent transition-colors hover:bg-accent/10">
                            Mover pra borda mais próxima
                        </button>
                        <button type="button" wire:click="excluirTokensForaDoLimite"
                            wire:confirm="Excluir {{ count($tokensForaDoLimiteIds) }} {{ Str::plural('token', count($tokensForaDoLimiteIds)) }} fora do limite? Essa ação não pode ser desfeita."
                            class="rounded border border-ember/50 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                            Excluir os tokens de fora
                        </button>
                    </div>
                </div>
            @endif

            <p class="w-full text-[.78rem] italic text-parchment/30">
                Largura/altura (em células) definem um limite real -- token não pode mais ser criado, arrastado ou redimensionado pra fora dessa área (fica preso na borda mais próxima). A câmera continua livre pra rolar além do contorno, pra dar espaço de navegar. Deixe em branco pra não ter limite nenhum (mesa infinita).
                @if ($mesa->tokens->isNotEmpty())
                    Trocar o layout reencaixa os tokens que já estão na mesa pra célula mais próxima.
                @endif
            </p>

            <div class="w-full border-t border-white/10 pt-3">
                <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Imagem de fundo (mapa)</label>
                <div class="flex flex-wrap items-center gap-2">
                    <input type="file" wire:model="novaImagemFundo" accept="image/*"
                        class="text-[.8rem] text-parchment/70 file:mr-2 file:rounded file:border file:border-accent/25 file:bg-white/[.04] file:px-3 file:py-1.5 file:text-parchment/70 file:text-[.75rem] file:uppercase">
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
                        Enviar
                    </button>
                    @if ($mesa->imagem_fundo)
                        <button type="button"
                            @click="if (! confirm('Remover a imagem de fundo da mesa?')) return;
                                $wire.removerImagemFundo().then(() => { ajustandoFundo = false })"
                            class="rounded border border-ember/40 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                            Remover imagem
                        </button>
                    @endif
                </div>
                @error('novaImagemFundo')
                    <p class="mt-1 text-[.75rem] text-ember">{{ $message }}</p>
                @enderror

                @if ($mesa->imagem_fundo)
                    <div class="mt-3 border-t border-white/10 pt-3">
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
                            Arraste a imagem no tabuleiro pra reposicionar e use a roda do mouse pra redimensionar, até o mapa encaixar na grade do jeito que você quer. "Salvar ajuste" grava a posição/tamanho; "Cancelar" descarta e volta pro último salvo.
                        </p>
                    </div>
                @endif
            </div>
        </div>
    @endif

    @if ($criandoToken)
        <div class="absolute left-[62px] top-0 z-30 flex w-80 max-w-[calc(100vw-5rem)] max-h-full flex-wrap items-center gap-2 overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl">
            <div>
                <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Tipo</label>
                <select wire:model.live="novoTokenTipo"
                    class="rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                    <option value="livre" class="bg-ink">Livre</option>
                    <option value="criatura" class="bg-ink">Criatura do catálogo</option>
                    <option value="jogador" class="bg-ink">Personagem de um jogador</option>
                </select>
            </div>

            @if ($novoTokenTipo === 'criatura')
                <div>
                    <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Criatura</label>
                    <select wire:model="novoTokenConteudoId"
                        class="min-w-[180px] rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                        <option value="" class="bg-ink">Selecione...</option>
                        @forelse ($conteudosDisponiveis as $moduloNome => $itens)
                            <optgroup label="{{ $moduloNome }}" class="bg-ink">
                                @foreach ($itens as $item)
                                    <option value="{{ $item->id }}" class="bg-ink">{{ $item->nome }}</option>
                                @endforeach
                            </optgroup>
                        @empty
                            <option value="" disabled class="bg-ink">Nenhum item de catálogo disponível</option>
                        @endforelse
                    </select>
                </div>
            @endif

            @if ($novoTokenTipo === 'jogador')
                <div>
                    <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Personagem</label>
                    <select wire:model="novoTokenFichaId"
                        class="min-w-[180px] rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                        <option value="" class="bg-ink">Selecione...</option>
                        @forelse ($fichasDisponiveis as $vinculo)
                            <option value="{{ $vinculo->ficha_id }}" class="bg-ink">{{ $vinculo->ficha->nome }} ({{ $vinculo->jogador->user->name }})</option>
                        @empty
                            <option value="" disabled class="bg-ink">Nenhum jogador com ficha vinculada nesta campanha</option>
                        @endforelse
                    </select>
                </div>
            @endif

            <input type="text" wire:model="novoTokenNome" @keydown.enter="$wire.criarToken(camX, camY)"
                placeholder="{{ $novoTokenTipo === 'criatura' ? 'Nome (opcional, usa o da criatura)' : ($novoTokenTipo === 'jogador' ? 'Nome (opcional, usa o da ficha)' : 'Nome do token (ex: Aragorn...)') }}"
                class="min-w-[220px] flex-1 rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
            <input type="color" wire:model="novoTokenCor" class="h-9 w-12 cursor-pointer rounded border border-accent/25 bg-transparent">
            <button type="button" @click="$wire.criarToken(camX, camY)"
                class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                Criar
            </button>
            <button type="button" wire:click="$set('criandoToken', false)"
                class="rounded border border-white/10 px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/40 transition-colors hover:text-parchment/70">
                Cancelar
            </button>
            <p class="w-full text-[.75rem] italic text-parchment/30">
                O token aparece bem no meio do que você está vendo na mesa agora.
                @if ($novoTokenTipo === 'criatura')
                    Os atributos da criatura ficam disponíveis pra ver/editar clicando no token depois.
                @elseif ($novoTokenTipo === 'jogador')
                    O jogador já pode mover o próprio token, e os atributos da ficha aparecem clicando nele.
                @endif
            </p>
        </div>
    @endif

    @if ($editandoIniciativa && $papel === 'mestre')
        <div class="absolute left-[62px] top-0 z-30 flex w-80 max-w-[calc(100vw-5rem)] max-h-full flex-col gap-3 overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-heading text-[.8rem] uppercase tracking-wider text-parchment/70">Rastreador de Iniciativa</h2>
                <button type="button" wire:click="$set('editandoIniciativa', false)" class="text-parchment/40 hover:text-parchment">
                    <svg class="h-4 w-4" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 2l8 8M10 2l-8 8"/></svg>
                </button>
            </div>

            @if ($tokens->isEmpty())
                <p class="text-[.8rem] italic text-parchment/30">Nenhum token na mesa ainda -- crie um token pra poder colocar na iniciativa.</p>
            @else
                <div class="flex flex-col gap-1.5">
                    @foreach ($tokens as $token)
                        <div wire:key="iniciativa-{{ $token->id }}" class="flex items-center gap-2.5 rounded border border-white/10 bg-white/[.03] px-3 py-1.5">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $token->cor }}"></span>
                            <span class="flex-1 truncate text-[.85rem] text-parchment/85">{{ $token->nome }}</span>
                            <input type="number" value="{{ $token->iniciativa }}" placeholder="--"
                                wire:change="definirIniciativa({{ $token->id }}, $event.target.value)"
                                class="w-16 rounded border border-accent/25 bg-white/[.04] px-2 py-1 text-center text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                            @if ($token->iniciativa !== null)
                                <button type="button" wire:click="definirIniciativa({{ $token->id }}, null)"
                                    class="shrink-0 text-[.7rem] text-parchment/35 underline decoration-dotted hover:text-parchment/65">
                                    tirar
                                </button>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="flex items-center gap-2 border-t border-white/10 pt-3">
                @if ($mesa->combate_ativo)
                    <button type="button" wire:click="encerrarCombate" wire:confirm="Encerrar o combate? A ordem de iniciativa vai ser apagada."
                        class="rounded border border-ember/40 px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                        Encerrar Combate
                    </button>
                @else
                    <button type="button" wire:click="iniciarCombate"
                        @if ($tokens->whereNotNull('iniciativa')->isEmpty()) disabled @endif
                        class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-40">
                        Iniciar Combate
                    </button>
                @endif
                <p class="text-[.72rem] italic text-parchment/30">Defina a iniciativa de cada personagem/inimigo acima e inicie o combate. Dá pra ajustar os valores a qualquer momento, mesmo com o combate já rolando.</p>
            </div>
        </div>
    @endif

    @if ($verHistoricoRolagens)
        <div class="absolute left-[62px] top-0 z-30 flex w-80 max-w-[calc(100vw-5rem)] max-h-full flex-col gap-3 overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-heading text-[.8rem] uppercase tracking-wider text-parchment/70">Histórico de Rolagens</h2>
                <button type="button" wire:click="$set('verHistoricoRolagens', false)" class="text-parchment/40 hover:text-parchment">
                    <svg class="h-4 w-4" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 2l8 8M10 2l-8 8"/></svg>
                </button>
            </div>

            @if ($autoresHistorico->count() > 1)
                <select wire:model.live="filtroAutorHistorico"
                    class="w-fit rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.8rem] text-parchment focus:border-accent/50 focus:outline-none">
                    <option value="" class="bg-ink">Todo mundo</option>
                    @foreach ($autoresHistorico as $autor)
                        <option value="{{ $autor }}" class="bg-ink">{{ $autor }}</option>
                    @endforeach
                </select>
            @endif

            @if ($historicoRolagens->isEmpty())
                <p class="text-[.8rem] italic text-parchment/30">Nenhuma rolagem ainda{{ $filtroAutorHistorico !== '' ? " de {$filtroAutorHistorico}" : '' }}.</p>
            @else
                <div class="flex max-h-96 flex-col gap-1.5 overflow-y-auto">
                    @foreach ($historicoRolagens as $rolagem)
                        <div wire:key="historico-{{ $rolagem->id }}" class="flex items-start justify-between gap-3 rounded border border-white/10 bg-white/[.03] px-3 py-1.5 text-[.82rem]">
                            <div class="min-w-0">
                                <span class="font-heading text-[.68rem] uppercase tracking-wider {{ $rolagem->autor_tipo === 'mestre' ? 'text-ember' : 'text-accent' }}">
                                    {{ $rolagem->autor_nome }}
                                </span>
                                <span class="italic {{ $rolagem->oculta ? 'text-ember/70' : 'text-parchment/70' }}">🎲 {{ $rolagem->texto }}</span>
                                @if ($rolagem->oculta)
                                    <span title="Visível só pra você" class="ml-1 rounded-full border border-ember/30 px-1.5 py-0.5 font-heading text-[.55rem] uppercase tracking-wider text-ember/70">🔒 oculto</span>
                                @endif
                            </div>
                            <span class="shrink-0 text-[.72rem] text-parchment/30">{{ $rolagem->created_at->format('d/m H:i') }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    @if ($editandoFog && $papel === 'mestre')
        <div class="absolute left-[62px] top-0 z-30 flex w-80 max-w-[calc(100vw-5rem)] max-h-full flex-wrap items-center gap-3 overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl">
            <div class="flex items-center gap-2">
                <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Névoa de Guerra</span>
                <button type="button" wire:click="alternarFog"
                    class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors {{ $mesa->fog_ativo ? 'border-emerald-600/40 text-emerald-300 hover:bg-emerald-600/10' : 'border-white/10 text-parchment/50 hover:border-white/20 hover:text-parchment/80' }}">
                    {{ $mesa->fog_ativo ? 'Ativa' : 'Inativa' }}
                </button>
            </div>

            @if ($mesa->fog_ativo)
                <div class="flex items-center gap-1.5">
                    {{-- border-emerald (fixo) pelo mesmo motivo do "Selecionar área" abaixo
                         -- accent varia por papel e coincide com ember pro mestre. --}}
                    <button type="button" @click="celulasSelecionadas = []" wire:click="$set('fogPincel', 'revelar')"
                        class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors {{ $fogPincel === 'revelar' ? 'border-emerald-400/50 bg-emerald-400/15 text-emerald-400' : 'border-white/10 text-parchment/50 hover:border-white/20' }}">
                        Revelar
                    </button>
                    <button type="button" @click="celulasSelecionadas = []" wire:click="$set('fogPincel', 'ocultar')"
                        class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors {{ $fogPincel === 'ocultar' ? 'border-ember/50 bg-ember/15 text-ember' : 'border-white/10 text-parchment/50 hover:border-white/20' }}">
                        Ocultar
                    </button>
                    {{--
                        border-lore (azul fixo) em vez de border-accent de propósito
                        aqui: "accent" é uma CSS custom property que muda por papel
                        (ver components/layouts/app.blade.php), e pro mestre --
                        único papel que vê este painel -- ela resolve pra exatamente
                        a mesma cor do ember. Usando accent aqui, o botão "Selecionar
                        área" ativo ficava visualmente idêntico ao "Ocultar" ativo,
                        mesmo sendo classes diferentes no código -- daí o pedido de
                        "cor diferente" nunca aparecia de verdade na tela.
                    --}}
                    <button type="button" @click="celulasSelecionadas = []" wire:click="$set('fogPincel', 'selecionar')"
                        class="rounded border px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider transition-colors {{ $fogPincel === 'selecionar' ? 'border-lore/50 bg-lore/15 text-lore' : 'border-white/10 text-parchment/50 hover:border-white/20' }}">
                        Selecionar área
                    </button>
                </div>

                <button type="button" wire:click="ocultarTudoFog"
                    wire:confirm="Apagar todas as áreas já reveladas? A mesa toda volta a ficar escondida dos jogadores."
                    class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                    Ocultar tudo
                </button>

                @if ($fogPincel === 'selecionar')
                    <p class="w-full text-[.75rem] italic text-parchment/30">
                        Segure e arraste no tabuleiro pra desenhar um retângulo -- ele marca (ou desmarca, se já estava marcada) cada célula dentro dele ao soltar. Dê um nome e salve como grupo pra poder revelar ou ocultar aquele cômodo inteiro com um clique só, depois.
                    </p>

                    <div class="flex w-full flex-wrap items-center gap-2" x-show="celulasSelecionadas.length > 0" x-cloak>
                        <input type="text" x-model="fogNomeGrupoNovo" placeholder="Nome do grupo (ex: Casa, Sala de estar)"
                            class="min-w-[220px] flex-1 rounded border border-lore/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-lore/50 focus:outline-none">
                        <button type="button"
                            @click="if (fogNomeGrupoNovo.trim() === '') return; $wire.criarGrupoFog(fogNomeGrupoNovo, celulasSelecionadas.map(c => [c.x, c.y])).then(() => { celulasSelecionadas = []; fogNomeGrupoNovo = ''; })"
                            class="shrink-0 rounded border border-lore/50 bg-lore/20 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment transition-colors hover:bg-lore/30">
                            Salvar grupo (<span x-text="celulasSelecionadas.length"></span> células)
                        </button>
                        <button type="button" @click="celulasSelecionadas = []"
                            class="shrink-0 rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/40 transition-colors hover:text-parchment/70">
                            Limpar seleção
                        </button>
                    </div>
                @elseif ($fogPincel === 'ocultar')
                    <p class="w-full text-[.75rem] italic text-parchment/30">
                        Segure e arraste no tabuleiro pra desenhar um retângulo -- toda a área dentro dele fica oculta ao soltar, não importa se já estava revelada antes.
                        Você sempre vê tudo (a névoa fica esmaecida por cima pra você); os jogadores só veem o que já foi revelado -- exceto o personagem que cada um controla, que sempre aparece pra ele.
                    </p>
                @else
                    <p class="w-full text-[.75rem] italic text-parchment/30">
                        Segure e arraste no tabuleiro pra desenhar um retângulo -- toda a área dentro dele é revelada pros jogadores ao soltar, não importa se já estava oculta antes.
                        Você sempre vê tudo (a névoa fica esmaecida por cima pra você); os jogadores só veem o que já foi revelado -- exceto o personagem que cada um controla, que sempre aparece pra ele.
                    </p>
                @endif

                @if ($fogGrupos->isNotEmpty())
                    <div class="w-full border-t border-white/10 pt-3">
                        <span class="mb-2 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/40">Grupos salvos</span>
                        <div class="flex flex-col gap-1.5">
                            @foreach ($fogGrupos as $grupo)
                                <div wire:key="fog-grupo-{{ $grupo->id }}" class="flex flex-wrap items-center gap-2 rounded border border-white/10 bg-white/[.03] px-3 py-1.5">
                                    <span class="flex-1 truncate text-[.82rem] text-parchment/80">{{ $grupo->nome }}</span>
                                    <span class="text-[.7rem] text-parchment/30">{{ $grupo->celulas_count }} célula(s)</span>
                                    <button type="button" wire:click="alternarGrupoFog({{ $grupo->id }}, true)"
                                        class="rounded border border-accent/40 px-2.5 py-1 font-heading text-[.65rem] uppercase tracking-wider text-accent transition-colors hover:bg-accent/10">
                                        Revelar
                                    </button>
                                    <button type="button" wire:click="alternarGrupoFog({{ $grupo->id }}, false)"
                                        class="rounded border border-ember/40 px-2.5 py-1 font-heading text-[.65rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                                        Ocultar
                                    </button>
                                    <button type="button" wire:click="excluirGrupoFog({{ $grupo->id }})"
                                        wire:confirm="Excluir o grupo &quot;{{ $grupo->nome }}&quot;? As células dele mantêm o estado atual -- só o atalho do grupo some."
                                        class="text-[.7rem] text-parchment/35 underline decoration-dotted hover:text-parchment/65">
                                        excluir
                                    </button>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            @else
                <p class="w-full text-[.75rem] italic text-parchment/30">Ative a névoa pra esconder partes do mapa dos jogadores até você revelar aos poucos.</p>
            @endif

            <button type="button" wire:click="$set('editandoFog', false)"
                class="ml-auto shrink-0 rounded border border-white/10 px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/40 transition-colors hover:text-parchment/70">
                Fechar
            </button>
        </div>
    @endif

    @if ($editandoParedes && $papel === 'mestre')
        <div class="absolute left-[62px] top-0 z-30 flex w-80 max-w-[calc(100vw-5rem)] max-h-full flex-wrap items-center gap-3 overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl">
            <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Paredes</span>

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

            <button type="button" wire:click="limparParedes"
                wire:confirm="Remover todas as paredes da mesa?"
                class="rounded border border-white/10 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80">
                Limpar todas
            </button>

            <p class="w-full text-[.75rem] italic text-parchment/30">
                Clique e arraste no tabuleiro pra desenhar uma parede, porta ou janela -- as pontas encaixam no canto da grade mais próximo. Porta bloqueia visão igual parede enquanto fechada, mas qualquer um pode abrir/fechar clicando nela (jogador só se o token dele estiver perto). Janela nunca bloqueia visão. Passe o mouse sobre uma parede existente e clique no × vermelho pra remover.
            </p>

            <button type="button" wire:click="$set('editandoParedes', false)"
                class="ml-auto shrink-0 rounded border border-white/10 px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-parchment/40 transition-colors hover:text-parchment/70">
                Fechar
            </button>
        </div>
    @endif

    @if ($carregandoLayoutSalvo && $papel === 'mestre')
        <div class="absolute left-[62px] top-0 z-30 flex w-80 max-w-[calc(100vw-5rem)] max-h-full flex-col gap-4 overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl">
            <div class="flex items-center justify-between gap-3">
                <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Carregar Mapa</span>
                <button type="button" wire:click="$set('carregandoLayoutSalvo', false)"
                    class="text-parchment/40 hover:text-parchment">
                    <svg class="h-4 w-4" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 2l8 8M10 2l-8 8"/></svg>
                </button>
            </div>

            <p class="text-[.75rem] italic text-parchment/30">
                Carregar um mapa troca o fundo, a grade, as paredes e as salas de névoa desta mesa pelos do layout escolhido. Tokens continuam onde estão (só reencaixam no grid novo); o que já foi revelado pros jogadores e o histórico do chat não mudam.
            </p>

            <div>
                <span class="mb-2 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/40">Meus layouts</span>
                @if ($meusLayouts->isEmpty())
                    <p class="text-[.8rem] italic text-parchment/30">
                        Você ainda não tem nenhum layout salvo. <a href="{{ route('mestre.layouts.create') }}" target="_blank" class="text-accent underline decoration-dotted hover:text-accent/70">Criar um novo</a> (abre em outra aba).
                    </p>
                @else
                    <div class="flex flex-col gap-1.5">
                        @foreach ($meusLayouts as $layoutItem)
                            <div wire:key="meu-layout-{{ $layoutItem->id }}" class="flex flex-wrap items-center gap-2 rounded border border-white/10 bg-white/[.03] px-3 py-1.5">
                                <span class="flex-1 truncate text-[.82rem] text-parchment/80">{{ $layoutItem->nome }}</span>
                                <span class="text-[.7rem] text-parchment/30">{{ $layoutItem->paredes_count }} {{ Str::plural('parede', $layoutItem->paredes_count) }} · {{ $layoutItem->grupos_count }} {{ Str::plural('sala', $layoutItem->grupos_count) }}</span>
                                <button type="button" wire:click="carregarLayoutSalvo({{ $layoutItem->id }})"
                                    wire:confirm="Carregar &quot;{{ $layoutItem->nome }}&quot;? Isso substitui o fundo, a grade, as paredes e as salas de névoa desta mesa."
                                    class="rounded border border-accent/40 px-2.5 py-1 font-heading text-[.65rem] uppercase tracking-wider text-accent transition-colors hover:bg-accent/10">
                                    Carregar
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div>
                <span class="mb-2 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/40">Comunidade</span>
                @if ($layoutsComunidade->isEmpty())
                    <p class="text-[.8rem] italic text-parchment/30">Nenhum layout público de outro mestre ainda.</p>
                @else
                    <div class="flex flex-col gap-1.5">
                        @foreach ($layoutsComunidade as $layoutItem)
                            <div wire:key="layout-comunidade-{{ $layoutItem->id }}" class="flex flex-wrap items-center gap-2 rounded border border-white/10 bg-white/[.03] px-3 py-1.5">
                                <span class="flex-1 truncate text-[.82rem] text-parchment/80">{{ $layoutItem->nome }}</span>
                                <span class="text-[.7rem] text-parchment/25 italic">por {{ $layoutItem->mestre->user->name ?? '?' }}</span>
                                <span class="text-[.7rem] text-parchment/30">{{ $layoutItem->paredes_count }} {{ Str::plural('parede', $layoutItem->paredes_count) }} · {{ $layoutItem->grupos_count }} {{ Str::plural('sala', $layoutItem->grupos_count) }}</span>
                                <button type="button" wire:click="carregarLayoutSalvo({{ $layoutItem->id }})"
                                    wire:confirm="Carregar &quot;{{ $layoutItem->nome }}&quot;? Isso substitui o fundo, a grade, as paredes e as salas de névoa desta mesa."
                                    class="rounded border border-accent/40 px-2.5 py-1 font-heading text-[.65rem] uppercase tracking-wider text-accent transition-colors hover:bg-accent/10">
                                    Carregar
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif

    @if ($posicionandoEstruturas && $papel === 'mestre')
        <div class="absolute left-[62px] top-0 z-30 flex w-80 max-w-[calc(100vw-5rem)] max-h-full flex-col gap-4 overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-4 shadow-2xl">
            <div class="flex items-center justify-between gap-3">
                <span class="font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Estruturas</span>
                <button type="button" wire:click="$set('posicionandoEstruturas', false)"
                    class="text-parchment/40 hover:text-parchment">
                    <svg class="h-4 w-4" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 2l8 8M10 2l-8 8"/></svg>
                </button>
            </div>

            <p class="text-[.75rem] italic text-parchment/30">
                Escolha uma estrutura e depois clique num ponto da mesa pra carimbar ela ali -- ADICIONA as paredes/portas/janelas dela ao que já existe, sem tirar nada. Pode repetir quantas vezes quiser, em pontos diferentes.
            </p>

            <div>
                <span class="mb-2 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/40">Minhas estruturas</span>
                @if ($minhasEstruturas->isEmpty())
                    <p class="text-[.8rem] italic text-parchment/30">
                        Você ainda não tem nenhuma estrutura salva. <a href="{{ route('mestre.estruturas.create') }}" target="_blank" class="text-accent underline decoration-dotted hover:text-accent/70">Criar uma nova</a> (abre em outra aba).
                    </p>
                @else
                    <div class="flex flex-col gap-1.5">
                        @foreach ($minhasEstruturas as $estruturaItem)
                            <div wire:key="minha-estrutura-{{ $estruturaItem->id }}" class="flex flex-wrap items-center gap-2 rounded border border-white/10 bg-white/[.03] px-3 py-1.5">
                                <span class="flex-1 truncate text-[.82rem] text-parchment/80">{{ $estruturaItem->nome }}</span>
                                <span class="text-[.7rem] text-parchment/30">{{ $estruturaItem->paredes_count }} {{ Str::plural('segmento', $estruturaItem->paredes_count) }}</span>
                                <button type="button"
                                    @click="estruturaArmada = { id: {{ $estruturaItem->id }}, nome: {{ json_encode($estruturaItem->nome) }}, paredes: {{ json_encode($estruturaItem->paredes->map(fn ($p) => ['x1' => $p->x1, 'y1' => $p->y1, 'x2' => $p->x2, 'y2' => $p->y2, 'ehPorta' => $p->eh_porta, 'ehJanela' => $p->eh_janela])) }} }; $wire.set('posicionandoEstruturas', false)"
                                    class="rounded border border-accent/40 px-2.5 py-1 font-heading text-[.65rem] uppercase tracking-wider text-accent transition-colors hover:bg-accent/10">
                                    Selecionar
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div>
                <span class="mb-2 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/40">Comunidade</span>
                @if ($estruturasComunidade->isEmpty())
                    <p class="text-[.8rem] italic text-parchment/30">Nenhuma estrutura pública de outro mestre ainda.</p>
                @else
                    <div class="flex flex-col gap-1.5">
                        @foreach ($estruturasComunidade as $estruturaItem)
                            <div wire:key="estrutura-comunidade-{{ $estruturaItem->id }}" class="flex flex-wrap items-center gap-2 rounded border border-white/10 bg-white/[.03] px-3 py-1.5">
                                <span class="flex-1 truncate text-[.82rem] text-parchment/80">{{ $estruturaItem->nome }}</span>
                                <span class="text-[.7rem] text-parchment/25 italic">por {{ $estruturaItem->mestre->user->name ?? '?' }}</span>
                                <span class="text-[.7rem] text-parchment/30">{{ $estruturaItem->paredes_count }} {{ Str::plural('segmento', $estruturaItem->paredes_count) }}</span>
                                <button type="button"
                                    @click="estruturaArmada = { id: {{ $estruturaItem->id }}, nome: {{ json_encode($estruturaItem->nome) }}, paredes: {{ json_encode($estruturaItem->paredes->map(fn ($p) => ['x1' => $p->x1, 'y1' => $p->y1, 'x2' => $p->x2, 'y2' => $p->y2, 'ehPorta' => $p->eh_porta, 'ehJanela' => $p->eh_janela])) }} }; $wire.set('posicionandoEstruturas', false)"
                                    class="rounded border border-accent/40 px-2.5 py-1 font-heading text-[.65rem] uppercase tracking-wider text-accent transition-colors hover:bg-accent/10">
                                    Selecionar
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif

    <div class="min-w-0 flex-1">
    <div class="flex flex-col items-start gap-4 lg:flex-row">

    <div class="min-w-0 flex-1">
    <div
        x-ref="viewport"
        {{--
            data-fundo-config carrega o config_json['fundo'] inicial pra
            carregarConfigFundoInicial() ler em x-init -- um data-attribute
            NUM FILHO do x-data (não no próprio elemento x-data, que fica
            alguns níveis acima), de propósito: ver o comentário grande
            perto de fundoLargura no x-data sobre por que esse valor NUNCA
            pode aparecer direto no texto do atributo x-data/x-init do
            elemento raiz.
        --}}
        data-fundo-config="{{ json_encode($mesa->config_json['fundo'] ?? null) }}"
        @wheel.prevent="ajustandoFundo ? ajustarEscalaFundo($event.deltaY < 0 ? 1 : -1) : ajustarZoom($event.deltaY < 0 ? 0.15 : -0.15)"
        {{--
            Névoa: os três pincéis ("revelar", "ocultar", "selecionar") usam
            o mesmo arraste-retângulo (iniciarRetanguloFog) -- ao soltar,
            "revelar"/"ocultar" fazem a área virar exatamente o estado do
            pincel escolhido (ver finalizarRetanguloFog() e
            MesaVirtualBoard::aplicarRetanguloFog()); "selecionar" só
            acumula do lado do cliente pra formar um grupo nomeado depois.

            Botão DIREITO do mouse ($event.button === 2) sempre move a
            câmera, não importa qual ferramenta esteja ativa -- assim dá
            pra reposicionar a mesa sem precisar desmarcar Paredes/Névoa/
            Régua/Desenhar toda vez. @contextmenu.prevent some com o menu
            de clique-direito do navegador (senão apareceria por cima da
            mesa toda vez que o botão direito for solto).
        --}}
        @contextmenu.prevent
        @mousedown="iniciarAcaoViewport($event, '{{ $mesa->grid_tipo }}', {{ json_encode($tokensPosJson) }}, {{ json_encode($desenhosJson) }})"
        @touchstart="iniciarAcaoViewport($event, '{{ $mesa->grid_tipo }}', {{ json_encode($tokensPosJson) }}, {{ json_encode($desenhosJson) }})"
        class="relative aspect-square w-full max-w-5xl overflow-hidden rounded border border-accent/25 bg-[#0d0d14] shadow-inner"
        :class="ajustandoFundo ? 'cursor-move' : ($wire.editandoParedes ? 'cursor-crosshair' : ($wire.editandoFog ? 'cursor-crosshair' : 'cursor-grab active:cursor-grabbing'))"
    >
        {{--
            Imagem do mapa -- <img> SEMPRE presente no DOM, não só quando
            $imagemFundoUrl existe (antes era um @if do Blade). Ir de "sem
            <img> nenhum" pra "<img> inserido" é uma mudança de ESTRUTURA
            do DOM logo na frente dos outros filhos do viewport -- e isso
            CONFUNDIA o morph do Livewire bem nesse elemento
            especificamente: depois de enviar a primeira imagem,
            @mousedown/@touchstart do PRÓPRIO viewport paravam de reagir
            (nem câmera arrastava mais), sem erro nenhum no console --
            confirmado isolando cada ação em sequência (abrir painel
            sozinho: tudo normal; enviar imagem: quebra a partir daí).
            Com o <img> sempre no mesmo lugar da árvore (só :src/:style
            mudam de texto, nunca a ESTRUTURA do DOM), o morph nunca
            precisa inserir/remover esse nó, e o bug sumiu. z-[0], acima
            só da cor de fundo do próprio viewport (bg-[#0d0d14], que é o
            PRÓPRIO background CSS do elemento, sempre atrás de qualquer
            filho dele, não importa z-index nenhum) e abaixo de tudo mais
            (grade, contorno do mapa, paredes, névoa, token).
            draggable="false" trava o "arrastar imagem pra salvar/abrir em
            outra aba" nativo do navegador, que brigaria com o arraste de
            recalibragem (iniciarArrasteFundo()) logo abaixo. select-none
            evita selecionar a imagem sem querer num clique-arraste
            rápido. Ver docs/decisoes-estruturais.md.
        --}}
        <img :src="{{ Js::from($imagemFundoUrl ?? '') }}"
            :style="estiloImagemFundo({{ $imagemFundoUrl ? 'true' : 'false' }})"
            draggable="false"
            class="pointer-events-none absolute z-[0] max-w-none select-none"
        >

        <div :style="estiloGradeOverlay('{{ $mesa->grid_tipo }}')"
            class="pointer-events-none absolute inset-0 z-[1]"
        ></div>

        @if ($papel === 'mestre')
            {{--
                x-if envolvendo o x-for, não x-show direto na <div> de
                dentro do loop -- x-show num elemento gerado por
                <template x-for> não esconde de verdade (mesmo bug já
                encontrado e documentado nesta mesma tela, ver o
                comentário de estiloPontoParede()/parede-del acima:
                "um x-show dentro de <template x-for> não escondia esse
                botão de verdade"). x-if evita o problema porque ele
                MONTA/DESMONTA o bloco inteiro do DOM, não só alterna
                display -- um mecanismo diferente do x-show, sem esse bug.
                Não é condicionado a $imagemFundoUrl (mesmo motivo do
                <img> acima -- fica sempre no mesmo lugar); na prática só
                importa quando tem imagem, já que "Ajustar posição/
                tamanho" (o botão que liga ajustandoFundo) só existe
                quando ela existe.
            --}}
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

        {{--
            Contorno de referência visual do tamanho do mapa (largura/
            altura opcionais, definidas no painel Layout) -- z-[2], abaixo
            até das paredes (z-[3]), só uma marcação de fundo; funciona
            pra qualquer grid_tipo, inclusive sem_grid. Não trava token
            nem câmera, que continuam podendo ir além dele.
        --}}
        @if ($mesa->largura && $mesa->altura)
            <div :style="estiloLimiteMapa({{ $mesa->largura }}, {{ $mesa->altura }})"
                class="pointer-events-none absolute z-[2] border-2 border-dashed border-accent/40"
            ></div>
        @endif

        {{--
            Paredes: barrinhas <div> rotacionadas via CSS (transform: rotate),
            NÃO um <svg> com <template x-for> dentro -- Alpine não escaneia
            direito o conteúdo de <template> quando ele está aninhado dentro
            de um elemento SVG (o <template> sempre analisa seu conteúdo no
            namespace HTML, então os elementos SVG clonados saem quebrados,
            com os atributos x1/y1/... vazios e a variável do loop
            "undefined"). Div normal, mesmo padrão já usado pra token e
            célula de névoa nesta mesma tela, não tem esse problema.

            z-[3] -- fica ACIMA do fundo mas ABAIXO da névoa (z-[5]). É essa
            ordem de camadas que faz a parede sumir pro jogador numa célula
            ainda não revelada, de graça, sem filtro nenhum no servidor: o
            div opaco da névoa (bg-black) cobre tudo que estiver embaixo
            dele, parede incluída.
        --}}
        {{-- @foreach do BLADE, não x-for do Alpine -- mesmo motivo (e
             mesmo bug) já documentado nos desenhos mais abaixo: um x-for
             sobre uma lista que muda de tamanho (parede criada/removida)
             fazia o Livewire remontar os clones do Alpine, que perdiam o
             escopo ("parede is not defined" no console) e deixavam o
             <template x-if="parede.ehPorta"> do botão de porta preso no
             branch errado -- bug real: depois de criar algumas paredes
             comuns, TODA parede ganhava um botão "Abrir" (e eles se
             multiplicavam a cada parede nova). Blade manda o HTML certo
             pronto a cada render, com wire:key estável por parede. --}}
        @foreach ($paredesJson as $parede)
            {{-- 'aberta' no wire:key: abrir/fechar a porta muda o class
                 mas não o :style -- com a mesma key o Livewire só
                 sincronizaria os atributos e apagaria o style posto pelo
                 Alpine (mesmo bug que fazia os tokens sumirem, ver o
                 <span hidden x-init> antes do loop dos tokens). Key nova
                 = nó novo, :style avaliado do zero. --}}
            <div wire:key="parede-{{ $parede['id'] }}-{{ $parede['aberta'] ? 'a' : 'f' }}"
                :style="estiloParede({{ $parede['x1'] }}, {{ $parede['y1'] }}, {{ $parede['x2'] }}, {{ $parede['y2'] }})"
                @class([
                    'pointer-events-none absolute z-[3] origin-left rounded-full',
                    'border-2 border-dashed border-lore bg-lore/30' => $parede['ehJanela'],
                    'bg-gold' => ! $parede['ehJanela'] && ! $parede['ehPorta'],
                    'border-2 border-dashed border-ember bg-transparent' => ! $parede['ehJanela'] && $parede['ehPorta'] && $parede['aberta'],
                    'bg-ember' => ! $parede['ehJanela'] && $parede['ehPorta'] && ! $parede['aberta'],
                ])
            ></div>
        @endforeach

        {{--
            Prévia fantasma da estrutura armada, seguindo o cursor
            (estruturaHoverMundo, atualizado em mover() mesmo sem nenhum
            botão pressionado) -- soma o deslocamento a cada segmento
            RELATIVO da estrutura, dando uma ideia de onde cada parede/
            porta/janela cairia se clicasse agora. `?? []`/`?. ` protegem
            contra estruturaArmada/estruturaHoverMundo ainda nulos (o
            x-for simplesmente não renderiza nada nesse caso).
        --}}
        <template x-for="(segmento, idx) in (estruturaArmada?.paredes ?? [])" :key="'fantasma-' + idx">
            <div :style="estiloParede(
                    segmento.x1 + (estruturaHoverMundo?.x ?? 0), segmento.y1 + (estruturaHoverMundo?.y ?? 0),
                    segmento.x2 + (estruturaHoverMundo?.x ?? 0), segmento.y2 + (estruturaHoverMundo?.y ?? 0)
                )"
                class="pointer-events-none absolute z-[3] origin-left rounded-full opacity-50"
                :class="segmento.ehJanela
                    ? 'border-2 border-dashed border-lore bg-lore/30'
                    : (!segmento.ehPorta ? 'bg-gold' : 'bg-ember')"
            ></div>
        </template>

        {{--
            Botão de abrir/fechar porta -- SEMPRE visível quando
            parede.ehPorta (não só dentro do painel "Paredes" como o
            marcador de exclusão logo abaixo: jogador nunca tem esse
            painel aberto, mas precisa poder clicar). z-[4], mesmo nível
            do marcador de exclusão -- ABAIXO da névoa (z-[5]), então
            fica escondido pelo mesmo motivo que a porta em si fica
            (célula ainda não revelada), sem vazar "tem uma porta aqui"
            através da névoa. Sem checagem de distância no cliente pro
            jogador -- o clique sempre manda pro servidor, que rejeita
            (403) se o token dele não estiver perto o bastante (ver
            MesaVirtualBoard::alternarPorta()); mesmo espírito de
            tolerância já aceito em moverToken() (autorização real só no
            back-end, sem pré-checagem client-side).
        --}}
        @foreach ($paredesJson as $parede)
            @if ($parede['ehPorta'])
                {{-- translate-y-3 extra (além do -translate-y-1/2 de
                     centralizar) -- desloca pra baixo do marcador
                     circular de excluir parede (h-5 w-5, mesmo ponto
                     central), que só aparece quando o painel Paredes
                     está aberto; sem esse deslocamento os dois ficam
                     exatamente sobrepostos e ilegíveis. --}}
                <button type="button" wire:key="porta-{{ $parede['id'] }}-{{ $parede['aberta'] ? 'a' : 'f' }}"
                    :style="estiloPontoParede({{ $parede['x1'] }}, {{ $parede['y1'] }}, {{ $parede['x2'] }}, {{ $parede['y2'] }})"
                    wire:click="alternarPorta({{ $parede['id'] }})"
                    @class([
                        'absolute z-[4] -translate-x-1/2 -translate-y-1/2 translate-y-3 whitespace-nowrap rounded border px-1.5 py-0.5 font-heading text-[.6rem] uppercase tracking-wider transition-colors',
                        'border-ember/60 bg-ink text-ember hover:bg-ember/20' => $parede['aberta'],
                        'border-emerald-600/50 bg-ink text-emerald-400 hover:bg-emerald-600/10' => ! $parede['aberta'],
                    ])
                >{{ $parede['aberta'] ? 'Fechar' : 'Abrir' }}</button>
            @endif
        @endforeach

        @if ($papel === 'mestre' && $editandoParedes)
            {{--
                Só aparece com o painel de Paredes aberto -- condicional do
                BLADE ($editandoParedes, propriedade do servidor), não
                x-show do Alpine: um x-show dentro de <template x-for> não
                escondia o elemento de verdade (a expressão avaliava false
                certinho, mas o "display:none" nunca era aplicado no clone
                gerado pelo x-for -- bug real encontrado testando essa
                tela). Como editandoParedes já dispara um re-render do
                Livewire toda vez que muda, um @if aqui já é reativo o
                bastante, sem depender do x-show pra isso.
            --}}
            @foreach ($paredesJson as $parede)
                <button type="button" wire:key="parede-del-{{ $parede['id'] }}"
                    :style="estiloPontoParede({{ $parede['x1'] }}, {{ $parede['y1'] }}, {{ $parede['x2'] }}, {{ $parede['y2'] }})"
                    wire:click="removerParede({{ $parede['id'] }})"
                    class="absolute z-[4] flex h-5 w-5 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border border-ember/60 bg-ink text-ember transition-colors hover:bg-ember/20"
                >
                    <svg class="h-2.5 w-2.5" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 2l8 8M10 2l-8 8"/></svg>
                </button>
            @endforeach

            {{-- prévia da parede sendo desenhada agora (só o mestre vê) --
                 muda de cor conforme $wire.desenhandoComoPorta/
                 desenhandoComoJanela, mesmo truque que a prévia do
                 retângulo de névoa já usa com $wire.fogPincel, pra avisar
                 o que está prestes a criar. --}}
            <div x-show="desenhandoParede" x-cloak
                :style="estiloParede(paredeInicio?.x ?? 0, paredeInicio?.y ?? 0, paredeFimAtual?.x ?? 0, paredeFimAtual?.y ?? 0)"
                class="pointer-events-none absolute z-[3] origin-left rounded-full"
                :class="$wire.desenhandoComoJanela ? 'bg-lore/60' : ($wire.desenhandoComoPorta ? 'bg-ember/60' : 'bg-gold/60')"
            ></div>
        @endif

        {{--
            Lista de desenhos pro destaque de "atingido" dos tokens -- num
            elemento SÓ, em vez de injetar o literal no :class de cada
            token (era assim antes). Bug real: criar uma linha/cone/círculo
            mudava o texto do :class de todo token; no morph o Livewire
            sincronizava os atributos do token com o HTML do servidor, que
            não tem `style` (quem põe é o :style do Alpine) -- apagava a
            posição/tamanho e o Alpine só reaplicava o :class (que mudou),
            não o :style (que não mudou). Todo token colapsava num canto
            da mesa ("os tokens somem"). Aqui o texto do x-init muda, o
            Alpine reexecuta e desenhosAtivos atualiza reativamente, sem
            o Livewire tocar em nenhum atributo dos tokens.
        --}}
        <span hidden x-init="desenhosAtivos = {{ json_encode($desenhosJson) }}"></span>

        @forelse ($tokens as $token)
            @php
                $tokenCelulaFog = ((int) floor($token->pos_x)) . '_' . ((int) floor($token->pos_y));
                $tokenEscondidoPelaFog = $mesa->fog_ativo
                    && $papel !== 'mestre'
                    && ! in_array($tokenCelulaFog, $fogRevelado, true)
                    && $token->controlado_por_jogador_id !== auth()->user()->jogador?->id;
            @endphp
            @if (($token->visivel || $papel === 'mestre') && ! $tokenEscondidoPelaFog)
                @php
                    $tokenImagemUrl = $token->imagem ? \Illuminate\Support\Facades\Storage::url($token->imagem) : null;
                @endphp
                <div
                    wire:key="token-{{ $token->id }}"
                    :style="estiloToken({{ $token->id }}, {{ $token->pos_x }}, {{ $token->pos_y }}, '{{ $token->cor }}', {{ $token->tamanho }}, {!! $tokenImagemUrl ? "'" . addslashes($tokenImagemUrl) . "'" : 'null' !!})"
                    {{--
                        Destaque de "atingido pela régua" -- combina o
                        desenho EM ANDAMENTO (local, antes de salvar) com os
                        já persistidos/transmitidos (desenhosAtivos, ver o
                        <span hidden x-init> antes deste @forelse -- NÃO
                        injetar o literal de desenhos aqui, apaga a posição
                        do token no morph). :class SOMA em cima do class=
                        estático abaixo, não substitui.
                    --}}
                    :class="tokenDestacado({{ $token->id }}, {{ $token->pos_x }}, {{ $token->pos_y }}, {{ $token->tamanho }}, desenhosAtivos) ? 'ring-4 ring-ember ring-offset-2 ring-offset-ink' : ''"
                    @if ($papel === 'mestre' || $token->controlado_por_jogador_id === auth()->user()->jogador?->id)
                        @mousedown.stop="iniciarArraste({{ $token->id }}, $event, {{ $token->tamanho }}, {{ $token->pos_x }}, {{ $token->pos_y }})"
                        @touchstart.stop="iniciarArraste({{ $token->id }}, $event, {{ $token->tamanho }}, {{ $token->pos_x }}, {{ $token->pos_y }})"
                        class="absolute z-10 flex -translate-x-1/2 -translate-y-1/2 cursor-grab select-none items-center justify-center overflow-hidden rounded-full border-2 border-white/40 text-[.65rem] font-heading text-ink shadow-lg hover:z-20 active:cursor-grabbing"
                    @else
                        class="absolute z-10 flex -translate-x-1/2 -translate-y-1/2 select-none items-center justify-center overflow-hidden rounded-full border-2 border-white/40 text-[.65rem] font-heading text-ink shadow-lg hover:z-20 {{ $token->visivel ? '' : 'opacity-40' }}"
                    @endif
                    title="{{ $token->nome }}{{ ! $token->visivel ? ' (oculto pro jogador)' : '' }}"
                >
                    @unless ($tokenImagemUrl)
                        {{ mb_strtoupper(mb_substr($token->nome, 0, 2)) }}
                    @endunless

                    @if ($token->condicoes->isNotEmpty())
                        {{-- faixa de bolinhas na base do círculo -- fica
                             DENTRO do token (overflow-hidden do pai já
                             recorta), sem precisar repetir a conta de
                             zoom/pan de estiloToken() pra posicionar algo
                             por fora dele. --}}
                        <div class="pointer-events-none absolute inset-x-0 bottom-0 flex items-center justify-center gap-0.5 bg-black/50 py-0.5"
                            title="{{ $token->condicoes->pluck('nome')->implode(', ') }}">
                            @foreach ($token->condicoes->take(4) as $condicao)
                                <span class="h-1 w-1 rounded-full bg-ember"></span>
                            @endforeach
                        </div>
                    @endif

                    @if ($papel === 'mestre')
                        {{--
                            x-show por raioTokenPx() -- o botão em si tem
                            tamanho FIXO (h-4 w-4 = 16px), que não acompanha
                            o zoom; o token, sim (raioTokenPx() tem um piso
                            de 7px de raio pra tamanho=1 quando bem afastado,
                            ver docs/decisoes-estruturais.md). Sem esse
                            x-show, nesse zoom o botão (e sua área de hover
                            invisível, já que fica opacity-0 até passar o
                            mouse) fica do tamanho do token inteiro ou maior,
                            cobrindo ele e disparando sem querer durante um
                            arraste/clique normal. Some só a FORMA de deletar
                            nesse zoom -- dá pra aproximar e deletar
                            normalmente.
                        --}}
                        <button type="button" @mousedown.stop wire:click.stop="removerToken({{ $token->id }})"
                            wire:confirm="Excluir esse token?"
                            x-show="raioTokenPx({{ $token->tamanho }}) >= 16"
                            class="absolute -right-1.5 -top-1.5 flex h-4 w-4 items-center justify-center rounded-full border border-ember/50 bg-ink text-ember opacity-0 transition-opacity hover:opacity-100 group-hover:opacity-100">
                            <svg class="h-2.5 w-2.5" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 2l8 8M10 2l-8 8"/></svg>
                        </button>
                    @endif
                </div>
            @endif
        @empty
            <p class="pointer-events-none absolute inset-0 flex items-center justify-center text-[.85rem] italic text-parchment/25">
                @if ($papel === 'mestre')
                    Nenhum token ainda. Clique em "+ Token" pra adicionar.
                @else
                    O mestre ainda não colocou nenhum token na mesa.
                @endif
            </p>
        @endforelse

        @if ($mesa->fog_ativo)
            {{-- {{ }} (escapado) de propósito, não {!! !!} -- json_encode() gera aspas
                 duplas literais, que fechariam esse atributo x-for="..." (também
                 delimitado por aspas duplas) no meio. O Blade escapa pra &quot; e o
                 navegador decodifica de volta antes do Alpine ler o atributo. --}}
            @if ($ehHex)
                {{-- sem contorno próprio -- só o preenchimento translúcido
                     por cima das linhas douradas da grade de fundo (já
                     corrigida, ver docs/decisoes-estruturais.md). --}}
                <template x-for="faixa in celulasFogOcultas({{ json_encode($fogRevelado) }}, 'hexagonal')" :key="faixa.x + '_' + faixa.y + '_' + faixa.largura">
                    <div :style="estiloFaixaFog(faixa, 'hexagonal')"
                        class="pointer-events-none absolute z-[5] -translate-x-1/2 -translate-y-1/2 {{ $papel === 'mestre' ? 'bg-ember/25' : 'bg-black' }}"
                    ></div>
                </template>
            @else
                <template x-for="faixa in celulasFogOcultas({{ json_encode($fogRevelado) }}, 'quadrado')" :key="faixa.x + '_' + faixa.y + '_' + faixa.largura">
                    <div :style="estiloFaixaFog(faixa, 'quadrado')"
                        class="pointer-events-none absolute z-[5] -translate-x-1/2 -translate-y-1/2 {{ $papel === 'mestre' ? 'border border-ember/20 bg-ember/25' : 'bg-black' }}"
                    ></div>
                </template>
            @endif
        @endif

        @if ($papel === 'mestre')
            {{-- destaque da área sendo marcada com o pincel "Selecionar área" --
                 puramente local (celulasSelecionadas nunca vai pro servidor até
                 o mestre salvar como grupo), por isso não precisa de nenhum
                 dado vindo do Blade aqui. --}}
            {{--
                lore (azul), não a cor de destaque do mestre, pra célula
                recém-marcada; quando ela já estava oculta pela névoa (ember
                por baixo, no bloco acima), some pra uma terceira cor
                (violeta) em vez de só empilhar duas camadas translúcidas por
                cima uma da outra -- assim fica claro, de relance, quais
                células da sala que está sendo desenhada já estavam
                escondidas dos jogadores.
            --}}
            @if ($ehHex)
                <template x-for="celula in celulasSelecionadas" :key="'sel-' + celula.x + '_' + celula.y">
                    <div :style="estiloCelulaFog(celula.x, celula.y, 'hexagonal')"
                        :class="celulaSelecaoJaOculta(celula.x, celula.y, {{ json_encode($fogRevelado) }}) ? 'bg-violet-500/40' : 'bg-lore/30'"
                        class="pointer-events-none absolute z-[6] -translate-x-1/2 -translate-y-1/2"
                    ></div>
                </template>
            @else
                <template x-for="celula in celulasSelecionadas" :key="'sel-' + celula.x + '_' + celula.y">
                    <div :style="estiloCelulaFog(celula.x, celula.y, 'quadrado')"
                        :class="celulaSelecaoJaOculta(celula.x, celula.y, {{ json_encode($fogRevelado) }})
                            ? 'bg-violet-500/40 border-2 border-violet-400'
                            : 'bg-lore/30 border-2 border-lore'"
                        class="pointer-events-none absolute z-[6] -translate-x-1/2 -translate-y-1/2"
                    ></div>
                </template>
            @endif

            {{-- retângulo sendo arrastado agora pelos pincéis "ocultar" e
                 "selecionar" -- cresce/encolhe seguindo o mouse; a cor muda
                 conforme o pincel ativo pra ficar claro o que vai acontecer
                 ao soltar. Em grade hexagonal desenha CADA célula do
                 arraste (celulasRetanguloFogPreview()) em vez de 1 retângulo
                 só -- um retângulo reto por cima de uma grade hexagonal
                 mostraria uma área diferente da que vai ser aplicada de
                 verdade ao soltar (linhas de hexágono são deslocadas, não
                 formam um retângulo). Quadrado continua com 1 <div> só
                 (mais barato pra arraste grande, ver comentário de
                 celulasFogOcultas()). --}}
            @if ($ehHex)
                <template x-for="celula in celulasRetanguloFogPreview()" :key="'prev-' + celula.x + '_' + celula.y">
                    <div x-show="retanguloFogAtivo" x-cloak
                        :style="estiloCelulaFog(celula.x, celula.y, 'hexagonal')"
                        :class="$wire.fogPincel === 'ocultar' ? 'bg-ember/20' : ($wire.fogPincel === 'revelar' ? 'bg-emerald-400/20' : 'bg-lore/20')"
                        class="pointer-events-none absolute z-[7] -translate-x-1/2 -translate-y-1/2"
                    ></div>
                </template>
            @else
                <div x-show="retanguloFogAtivo" x-cloak
                    :style="estiloRetanguloFog(retanguloFogInicio, retanguloFogAtual)"
                    :class="$wire.fogPincel === 'ocultar' ? 'border-ember bg-ember/20' : ($wire.fogPincel === 'revelar' ? 'border-emerald-400 bg-emerald-400/20' : 'border-lore bg-lore/20')"
                    class="pointer-events-none absolute z-[7] border-2"
                ></div>
            @endif
        @endif

        {{--
            Régua (linha/cone/círculo) e desenho livre já SALVOS/
            transmitidos -- z-[8] fica acima da névoa (z-[5]-[7]) mas
            abaixo dos tokens (z-10), pro token continuar sendo o foco
            visual principal; o rótulo (nome + tamanho + contagem) e o
            botão de remover ficam em z-[11], acima até dos tokens, pra
            sempre dar pra clicar mesmo com um token em cima da régua.

            @foreach do BLADE em vez de x-for do Alpine de propósito --
            um x-for sobre um array que muda de tamanho (novo desenho
            criado, removido) tem um bug real e já documentado neste
            arquivo (ver "parede is not defined" nas entradas de
            docs/decisoes-estruturais.md): o Livewire remonta o DOM e o
            Alpine, num instante entre um render e outro, tenta reler o
            item do x-for antes de re-vincular o escopo, jogando
            "desenho is not defined" no console -- e nesse instante o
            <template x-if> de dentro pode ficar preso mostrando o
            branch de tipo ERRADO (ex: um círculo OU linha residual
            aparecendo pra QUALQUER tipo de desenho), até o próximo
            evento reativo consertar sozinho. Tokens nunca tiveram esse
            problema porque sempre foram um @foreach do Blade puro (ver
            token abaixo) -- trocando pro mesmo padrão aqui, o problema
            desaparece de vez: o Blade já manda o HTML certo pronto a
            cada render, sem o Alpine precisar reconciliar uma lista.
        --}}
        @foreach ($desenhosJson as $desenho)
            @php
                $dadosDesenho = $desenho['dados'];
                $ehDonoOuMestre = $desenho['autorUserId'] === (int) Auth::id() || $papel === 'mestre';

                // tamanho em unidades de mundo -> texto legível conforme o
                // tipo de grid da mesa: "N quadrados"/"N hexágonos" quando
                // tem grid (a unidade de mundo JÁ é 1 célula), "N m" numa
                // mesa sem_grid (aí não existe célula nenhuma pra contar,
                // então converte pra metros usando 1 unidade = 1.5m -- a
                // mesma equivalência de "1 quadrado de 5 pés" já comum em
                // sistemas d20, adotada aqui só como referência visual, não
                // como regra de jogo nenhuma).
                $distanciaMundo = match ($desenho['tipo']) {
                    'circulo' => (float) $dadosDesenho['raio'],
                    'linha' => hypot($dadosDesenho['x2'] - $dadosDesenho['x1'], $dadosDesenho['y2'] - $dadosDesenho['y1']),
                    'cone' => hypot($dadosDesenho['alvoX'] - $dadosDesenho['origemX'], $dadosDesenho['alvoY'] - $dadosDesenho['origemY']),
                    default => null,
                };

                $tamanhoLabel = null;
                if ($distanciaMundo !== null) {
                    $formatarNumero = fn (float $n) => rtrim(rtrim(number_format($n, 1), '0'), '.');

                    $tamanhoLabel = match ($mesa->grid_tipo) {
                        'hexagonal' => $formatarNumero($distanciaMundo).' hex'.($distanciaMundo == 1 ? 'ágono' : 'ágonos'),
                        'sem_grid' => $formatarNumero($distanciaMundo * 1.5).' m',
                        default => $formatarNumero($distanciaMundo).' quadrado'.($distanciaMundo == 1 ? '' : 's'),
                    };
                }

                // ponto de ancoragem do rótulo, em unidades de mundo -- os 4
                // tipos guardam os campos com nomes diferentes em 'dados'
                // (ver App\Models\MesaDesenho), então cada um precisa do seu
                // próprio par de coordenadas aqui.
                [$rotuloX1, $rotuloY1, $rotuloX2, $rotuloY2] = match ($desenho['tipo']) {
                    'linha' => [$dadosDesenho['x1'], $dadosDesenho['y1'], $dadosDesenho['x2'], $dadosDesenho['y2']],
                    'cone' => [$dadosDesenho['origemX'], $dadosDesenho['origemY'], $dadosDesenho['alvoX'], $dadosDesenho['alvoY']],
                    'circulo' => [$dadosDesenho['origemX'], $dadosDesenho['origemY'], $dadosDesenho['origemX'], $dadosDesenho['origemY']],
                    'livre' => [
                        $dadosDesenho['pontos'][0]['x'] ?? 0, $dadosDesenho['pontos'][0]['y'] ?? 0,
                        $dadosDesenho['pontos'][0]['x'] ?? 0, $dadosDesenho['pontos'][0]['y'] ?? 0,
                    ],
                };
            @endphp
            <div wire:key="desenho-{{ $desenho['id'] }}">
                @if ($desenho['tipo'] === 'linha')
                    <div :style="estiloDesenhoLinha({{ $dadosDesenho['x1'] }}, {{ $dadosDesenho['y1'] }}, {{ $dadosDesenho['x2'] }}, {{ $dadosDesenho['y2'] }}, {{ $dadosDesenho['largura'] }}) + 'background-color:' + corPorUsuario({{ (int) $desenho['autorUserId'] }}) + '80;'"
                        class="pointer-events-none absolute z-[8] origin-left rounded-full"
                    ></div>
                @elseif ($desenho['tipo'] === 'circulo')
                    <div :style="estiloDesenhoCirculo({{ $dadosDesenho['origemX'] }}, {{ $dadosDesenho['origemY'] }}, {{ $dadosDesenho['raio'] }}) + 'background-color:' + corPorUsuario({{ (int) $desenho['autorUserId'] }}) + '33; border: 2px solid ' + corPorUsuario({{ (int) $desenho['autorUserId'] }}) + ';'"
                        class="pointer-events-none absolute z-[8] rounded-full"
                    ></div>
                @elseif ($desenho['tipo'] === 'cone')
                    <svg class="pointer-events-none absolute inset-0 z-[8] h-full w-full overflow-visible">
                        <polygon :points="pontosDesenhoCone({{ $dadosDesenho['origemX'] }}, {{ $dadosDesenho['origemY'] }}, {{ $dadosDesenho['alvoX'] }}, {{ $dadosDesenho['alvoY'] }})"
                            :fill="corPorUsuario({{ (int) $desenho['autorUserId'] }})" fill-opacity="0.25"
                            :stroke="corPorUsuario({{ (int) $desenho['autorUserId'] }})" stroke-width="2"
                        ></polygon>
                    </svg>
                @elseif ($desenho['tipo'] === 'livre')
                    <svg class="pointer-events-none absolute inset-0 z-[8] h-full w-full overflow-visible">
                        <polyline :points="pontosTelaLivre({{ json_encode($dadosDesenho['pontos']) }})" fill="none"
                            :stroke="corPorUsuario({{ (int) $desenho['autorUserId'] }})" stroke-width="3"
                            stroke-linecap="round" stroke-linejoin="round"
                        ></polyline>
                    </svg>
                @endif

                {{--
                    rótulo (autor + tamanho + contagem) e botão de remover --
                    só o dono do desenho ou o mestre conseguem clicar (o "×"
                    só aparece nesses casos; os outros ainda veem o rótulo,
                    só sem poder apagar).

                    'livre' NÃO tem esse rótulo -- a pedido do usuário, que
                    achou estranho um "x pra clicar + nome de quem
                    escreveu" boiando em cima de um traço de pincel; pra
                    apagar um traço livre agora existe a ferramenta
                    "Borracha" (ver botão "Borracha" no painel Desenhar e
                    tentarApagarEm() abaixo), que apaga passando por cima do
                    traço em vez de precisar acertar um "×" pequeno. As
                    formas de régua (linha/cone/círculo) continuam com o
                    rótulo normal -- elas precisam mostrar a contagem de
                    atingidos, então remover o rótulo ali tiraria
                    informação útil, não só o "×".
                --}}
                @if ($desenho['tipo'] !== 'livre')
                    <div :style="estiloPontoParede({{ $rotuloX1 }}, {{ $rotuloY1 }}, {{ $rotuloX2 }}, {{ $rotuloY2 }})"
                        class="pointer-events-none absolute z-[11] flex -translate-x-1/2 -translate-y-1/2 items-center gap-1.5 whitespace-nowrap rounded border border-white/10 bg-ink/80 px-1.5 py-0.5 text-[.65rem] text-parchment/70 backdrop-blur-sm"
                    >
                        <span>{{ $desenho['autorNome'] }}</span>
                        @if ($tamanhoLabel)
                            <span class="text-parchment/50">-- {{ $tamanhoLabel }}</span>
                        @endif
                        <span x-text="'-- ' + contarAtingidos({{ json_encode($desenho) }}, {{ json_encode($tokensPosJson) }}) + ' atingido(s)'"></span>
                        @if ($ehDonoOuMestre)
                            <button type="button" wire:click="removerDesenho({{ $desenho['id'] }})"
                                class="pointer-events-auto ml-1 text-ember hover:text-ember/70">×</button>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach

        {{--
            Prévia ao vivo do que EU estou desenhando agora, antes de
            soltar/salvar -- <template x-if> em vez de x-show DE PROPÓSITO
            (bug real encontrado testando esta função): Alpine, quando
            `x-show` e `:style` ficam no MESMO elemento, às vezes deixa o
            `:style` reativo sobrescrever o `display:none` que o `x-show`
            tinha acabado de aplicar (a reatividade de um pisa na do
            outro), fazendo a prévia de OUTRA ferramenta continuar visível
            por engano -- exatamente o "aparece um círculo E uma linha
            juntos, não importa a ferramenta escolhida" relatado pelo
            usuário. `x-if` não sofre disso porque o elemento nem EXISTE
            no DOM quando a condição é falsa -- nada pra sobrescrever.
        --}}
        <template x-if="desenhandoForma && desenhoFerramenta === 'linha'">
            <div :style="estiloDesenhoLinha(desenhoInicio?.x ?? 0, desenhoInicio?.y ?? 0, desenhoAtual?.x ?? 0, desenhoAtual?.y ?? 0, 1) + 'background-color:' + corPorUsuario({{ (int) Auth::id() }}) + '80;'"
                class="pointer-events-none absolute z-[8] origin-left rounded-full"
            ></div>
        </template>
        <template x-if="desenhandoForma && desenhoFerramenta === 'circulo'">
            <div :style="estiloDesenhoCirculo(desenhoInicio?.x ?? 0, desenhoInicio?.y ?? 0, (desenhoAtual && desenhoInicio) ? Math.hypot(desenhoAtual.x - desenhoInicio.x, desenhoAtual.y - desenhoInicio.y) : 0) + 'background-color:' + corPorUsuario({{ (int) Auth::id() }}) + '33; border: 2px dashed ' + corPorUsuario({{ (int) Auth::id() }}) + ';'"
                class="pointer-events-none absolute z-[8] rounded-full"
            ></div>
        </template>
        <template x-if="desenhandoForma && desenhoFerramenta === 'cone'">
            <svg class="pointer-events-none absolute inset-0 z-[8] h-full w-full overflow-visible">
                <polygon :points="pontosDesenhoCone(desenhoInicio?.x ?? 0, desenhoInicio?.y ?? 0, desenhoAtual?.x ?? 0, desenhoAtual?.y ?? 0)"
                    :fill="corPorUsuario({{ (int) Auth::id() }})" fill-opacity="0.25"
                    :stroke="corPorUsuario({{ (int) Auth::id() }})" stroke-width="2" stroke-dasharray="4"
                ></polygon>
            </svg>
        </template>
        <template x-if="desenhandoForma && desenhoFerramenta === 'livre'">
            <svg class="pointer-events-none absolute inset-0 z-[8] h-full w-full overflow-visible">
                <polyline :points="pontosTelaLivre(desenhoPontosLivres)" fill="none"
                    :stroke="corPorUsuario({{ (int) Auth::id() }})" stroke-width="3"
                    stroke-linecap="round" stroke-linejoin="round"
                ></polyline>
            </svg>
        </template>
        {{-- Círculo mostrando o alcance da Borracha em volta do cursor,
             só pra dar noção do que vai ser tocado/apagado enquanto
             arrasta. --}}
        <template x-if="desenhoFerramenta === 'borracha' && desenhoAtual">
            <div :style="estiloDesenhoCirculo(desenhoAtual?.x ?? 0, desenhoAtual?.y ?? 0, 0.35)"
                class="pointer-events-none absolute z-[8] rounded-full border-2 border-ember/70"
            ></div>
        </template>
        <template x-if="desenhandoForma && desenhoFerramenta !== 'livre' && desenhoFerramenta !== 'borracha' && desenhoAtual">
        <div
            :style="estiloPontoParede(desenhoAtual?.x ?? 0, desenhoAtual?.y ?? 0, desenhoAtual?.x ?? 0, desenhoAtual?.y ?? 0)"
            class="pointer-events-none absolute z-[11] -translate-x-1/2 translate-y-3 whitespace-nowrap rounded border border-accent/30 bg-ink/80 px-1.5 py-0.5 text-[.65rem] text-accent/90 backdrop-blur-sm"
            x-text="montarDesenhoEmAndamento()
                ? (formatarTamanho(tamanhoDesenhoEmAndamento(), '{{ $mesa->grid_tipo }}') + ' -- ' + contarAtingidos(montarDesenhoEmAndamento(), desenhoTokensSnapshot) + ' atingido(s)')
                : ''"
        ></div>
        </template>

        {{--
            Rastro do arraste -- uma linha ligando de onde o token estava
            (arrasteInicioMundo) até onde está agora (posicoesLocais), pra
            dar noção de onde começou a andar. Reaproveita estiloParede()
            (mesma barrinha rotacionada que já desenha parede/régua-linha)
            -- some junto com a distância, mesma condição de x-if.

            z-[25] (acima do token: normal z-10, mas hover:z-20 se aplica
            durante boa parte do arraste, já que o cursor tende a ficar sobre
            o próprio token sendo arrastado) -- antes ficava em
            z-[9], ABAIXO do token; num token grande (3=enorme, 4=
            descomunal) o próprio círculo/imagem do token, sendo bem maior
            que uma célula, cobria o trecho inicial da linha por cima do
            centro real, dando a impressão de que o rastro "começava na
            borda" do token em vez do centro -- na verdade só estava
            escondido atrás dele. Ver docs/decisoes-estruturais.md.
        --}}
        <template x-if="arrastando !== null && distanciaArrasteAtual('{{ $mesa->grid_tipo }}') !== null">
            <div
                :style="estiloParede(arrasteInicioMundo.x, arrasteInicioMundo.y, posicoesLocais[arrastando].x, posicoesLocais[arrastando].y)"
                class="pointer-events-none absolute z-[25] origin-left rounded-full bg-accent/50"
            ></div>
        </template>

        {{--
            Quantas casas o token já andou nesse arraste -- some assim
            que soltar (arrastando volta a null em soltar()), igual a
            prévia da régua acima. Reaproveita formatarTamanho() (mesma
            função da régua) pra ficar consistente com quadrados/
            hexágonos/metros conforme o grid da mesa.

            O deslocamento pra baixo (margin-top) usa raioTokenPx() em vez
            de uma classe translate fixa -- um token grande (3/4) tem um
            raio de tela bem maior que o deslocamento fixo que existia
            antes, e o próprio token acabava cobrindo o rótulo "N casas".
        --}}
        <template x-if="arrastando !== null && distanciaArrasteAtual('{{ $mesa->grid_tipo }}') !== null">
            <div
                :style="estiloPontoParede(posicoesLocais[arrastando].x, posicoesLocais[arrastando].y, posicoesLocais[arrastando].x, posicoesLocais[arrastando].y) + 'margin-top:' + (raioTokenPx(arrastandoTamanho) + 8) + 'px;'"
                class="pointer-events-none absolute z-[25] -translate-x-1/2 -translate-y-1/2 whitespace-nowrap rounded border border-accent/30 bg-ink/80 px-1.5 py-0.5 text-[.65rem] text-accent/90 backdrop-blur-sm"
                x-text="formatarTamanho(distanciaArrasteAtual('{{ $mesa->grid_tipo }}'), '{{ $mesa->grid_tipo }}')"
            ></div>
        </template>
    </div>

    <p class="mt-3 text-[.78rem] italic text-parchment/25">
        Arraste um token pra mover, clique nele pra ver/editar, arraste o fundo pra mover a câmera e use a roda do mouse (ou os botões) pra dar zoom.
        {{ $papel === 'mestre' ? 'Você move e edita qualquer token; jogadores só os deles.' : '' }}
        @if ($mesa->grid_tipo !== 'sem_grid')
            O token encaixa na célula {{ $mesa->grid_tipo === 'hexagonal' ? 'hexagonal' : 'quadrada' }} mais próxima ao soltar.
        @endif
    </p>
    </div>

    <div class="flex w-full shrink-0 flex-col gap-4 lg:w-auto lg:flex-row lg:items-start">

    @if ($tokenSelecionado)
        <div wire:key="painel-token-{{ $tokenSelecionado->id }}"
            class="order-first max-h-[85vh] w-full overflow-y-auto rounded border border-accent/30 bg-[#14141c] p-6 shadow-2xl lg:w-80">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="font-heading text-lg text-parchment">
                        {{ $tokenSelecionado->ehCriatura() ? 'Criatura' : ($tokenSelecionado->ehPersonagem() ? 'Personagem' : 'Token') }}
                    </h2>
                    <button type="button" wire:click="fecharToken" class="text-parchment/40 hover:text-parchment">
                        <svg class="h-4 w-4" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 2l8 8M10 2l-8 8"/></svg>
                    </button>
                </div>

                @if ($tokenSelecionado->ehCriatura())
                    <p class="mb-4 text-[.78rem] italic text-parchment/35">
                        Vem de "{{ $tokenSelecionado->moduloConteudo->nome ?? '?' }}" no catálogo -- editar aqui muda só esse token, não o item original.
                    </p>
                @elseif ($tokenSelecionado->ehPersonagem())
                    <p class="mb-4 text-[.78rem] italic text-parchment/35">
                        Ficha de {{ $tokenSelecionado->ficha?->nome ?? '?' }} -- editar aqui só ajusta os recursos "atual"; os outros atributos só mudam na ficha do jogador.
                    </p>
                @endif

                <div class="flex flex-col gap-3">
                    <div>
                        <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Nome</label>
                        <input type="text" wire:model="tokenEditNome"
                            class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.9rem] text-parchment focus:border-accent/50 focus:outline-none">
                    </div>

                    <div class="flex items-end gap-3">
                        <div>
                            <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Cor</label>
                            <input type="color" wire:model="tokenEditCor" class="h-9 w-16 cursor-pointer rounded border border-accent/25 bg-transparent">
                        </div>

                        <div class="flex-1">
                            <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Tamanho</label>
                            <select wire:model="tokenEditTamanho"
                                class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                                <option value="1" class="bg-ink">Normal (1x1)</option>
                                <option value="2" class="bg-ink">Grande (2x2)</option>
                                <option value="3" class="bg-ink">Enorme (3x3)</option>
                                <option value="4" class="bg-ink">Descomunal (4x4)</option>
                            </select>
                        </div>
                    </div>

                    <div class="border-t border-white/10 pt-3">
                        <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">Imagem do token</label>
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="file" wire:model="tokenEditImagem" accept="image/*"
                                class="max-w-full text-[.78rem] text-parchment/70 file:mr-2 file:rounded file:border file:border-accent/25 file:bg-white/[.04] file:px-2.5 file:py-1.5 file:text-parchment/70 file:text-[.72rem] file:uppercase">
                            <button type="button" wire:click="enviarImagemToken"
                                wire:loading.attr="disabled" wire:target="tokenEditImagem,enviarImagemToken"
                                class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 disabled:opacity-50">
                                Enviar
                            </button>
                            @if ($tokenSelecionado->imagem)
                                <button type="button" wire:click="removerImagemToken" wire:confirm="Remover a imagem desse token?"
                                    class="rounded border border-ember/40 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                                    Remover
                                </button>
                            @endif
                        </div>
                        @error('tokenEditImagem')
                            <p class="mt-1 text-[.75rem] text-ember">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-[.72rem] italic text-parchment/30">Sem imagem, o token mostra as iniciais do nome numa bolinha colorida.</p>
                    </div>

                    @if ($condicoesDisponiveis->isNotEmpty())
                        <div class="border-t border-white/10 pt-3">
                            <span class="mb-2 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Condições</span>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($condicoesDisponiveis as $condicao)
                                    @php $ligada = $tokenSelecionado->condicoes->contains('id', $condicao->id); @endphp
                                    <button type="button" wire:click="alternarCondicaoToken({{ $condicao->id }})"
                                        title="{{ $condicao->descricao }}"
                                        class="rounded-full border px-2.5 py-1 text-[.72rem] transition-colors {{ $ligada ? 'border-ember/60 bg-ember/15 text-ember' : 'border-white/15 text-parchment/45 hover:border-white/30' }}">
                                        {{ $condicao->nome }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($tokenSelecionado->ehCriatura())
                        @php $campos = $tokenSelecionado->moduloConteudo?->modulo?->campos ?? collect(); @endphp

                        @if ($campos->isNotEmpty())
                            <div class="mt-2 border-t border-white/10 pt-3">
                                <div class="mb-2 flex items-center justify-between">
                                    <span class="font-heading text-[.7rem] uppercase tracking-[.15em] text-accent/50">Atributos</span>
                                    <button type="button" wire:click="resetarAtributosToken"
                                        class="text-[.7rem] text-parchment/35 underline decoration-dotted hover:text-parchment/65">
                                        restaurar do catálogo
                                    </button>
                                </div>

                                <div class="flex flex-col gap-2.5">
                                    @foreach ($campos as $campo)
                                        {{-- modo=tabela guarda um mapa nível=>valor -- um token não tem
                                             "nível" pra resolver a tabela, então não tem o que
                                             mostrar/editar aqui (ver salvarToken(), que preserva o
                                             valor original em vez de tentar corrigir isto). --}}
                                        @continue($campo->ehTabela())
                                        <div>
                                            <label class="mb-1 block text-[.72rem] uppercase tracking-wider text-parchment/40">{{ $campo->nome }}</label>

                                            @if ($campo->tipo === 'booleano')
                                                <label class="flex w-fit cursor-pointer items-center gap-3">
                                                    <span class="relative">
                                                        <input type="checkbox" wire:model="tokenEditAtributos.{{ $campo->id }}" class="peer sr-only">
                                                        <span class="block h-6 w-11 rounded-full bg-white/10 transition-colors peer-checked:bg-accent/60"></span>
                                                        <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-5"></span>
                                                    </span>
                                                </label>
                                            @elseif ($campo->tipo === 'lista')
                                                <select wire:model="tokenEditAtributos.{{ $campo->id }}"
                                                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment focus:border-accent/50 focus:outline-none">
                                                    <option value="" class="bg-ink">--</option>
                                                    @foreach (($campo->opcoes_json ?? []) as $opcao)
                                                        <option value="{{ $opcao }}" class="bg-ink">{{ $opcao }}</option>
                                                    @endforeach
                                                </select>
                                            @elseif ($campo->tipo === 'numero')
                                                <input type="number" step="any" wire:model="tokenEditAtributos.{{ $campo->id }}"
                                                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment focus:border-accent/50 focus:outline-none">
                                            @else
                                                <input type="text" wire:model="tokenEditAtributos.{{ $campo->id }}"
                                                    class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment focus:border-accent/50 focus:outline-none">
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @elseif ($tokenSelecionado->ehPersonagem() && $dadosFichaToken)
                        <div class="mt-2 border-t border-white/10 pt-3">
                            <span class="mb-2 block font-heading text-[.7rem] uppercase tracking-[.15em] text-accent/50">Atributos da ficha</span>

                            <div class="mb-3 flex flex-wrap items-center gap-1.5">
                                <span class="mr-1 text-[.68rem] text-parchment/40">Próxima rolagem de atributo:</span>
                                <button type="button" wire:click="$set('modoRolagemAtributo', 'normal')"
                                    class="rounded border px-2.5 py-1 font-heading text-[.62rem] uppercase tracking-wider transition-colors {{ $modoRolagemAtributo === 'normal' ? 'border-accent/50 bg-accent/15 text-accent' : 'border-white/10 text-parchment/45 hover:border-white/20' }}">
                                    Normal
                                </button>
                                <button type="button" wire:click="$set('modoRolagemAtributo', 'vantagem')"
                                    class="rounded border px-2.5 py-1 font-heading text-[.62rem] uppercase tracking-wider transition-colors {{ $modoRolagemAtributo === 'vantagem' ? 'border-accent/50 bg-accent/15 text-accent' : 'border-white/10 text-parchment/45 hover:border-white/20' }}">
                                    Vantagem
                                </button>
                                <button type="button" wire:click="$set('modoRolagemAtributo', 'desvantagem')"
                                    class="rounded border px-2.5 py-1 font-heading text-[.62rem] uppercase tracking-wider transition-colors {{ $modoRolagemAtributo === 'desvantagem' ? 'border-accent/50 bg-accent/15 text-accent' : 'border-white/10 text-parchment/45 hover:border-white/20' }}">
                                    Desvantagem
                                </button>
                            </div>

                            <div class="flex flex-col gap-2.5">
                                @foreach ($dadosFichaToken['modulosFicha']->flatMap(fn ($m) => $m->campos) as $campo)
                                    @continue(! in_array($campo->tipo, ['numero', 'dado']))
                                    @php $info = $dadosFichaToken['valores'][$campo->id] ?? ['maximo' => null, 'atual' => null]; @endphp
                                    <div>
                                        <label class="mb-1 block text-[.72rem] uppercase tracking-wider text-parchment/40">{{ $campo->nome }}</label>

                                        @if ($campo->rastreia_atual)
                                            @php $atual = $info['atual'] ?? $info['maximo']; @endphp
                                            <div class="flex items-center gap-2">
                                                <button type="button" wire:click="ajustarRecursoTokenFicha({{ $campo->id }}, -1)" class="rounded border border-accent/25 px-2 py-1 text-parchment/70 hover:text-parchment">-1</button>
                                                <span class="min-w-[2.5rem] text-center text-parchment">{{ $atual ?? 0 }}{{ is_numeric($info['maximo']) ? ' / '.$info['maximo'] : '' }}</span>
                                                <button type="button" wire:click="ajustarRecursoTokenFicha({{ $campo->id }}, 1)" class="rounded border border-accent/25 px-2 py-1 text-parchment/70 hover:text-parchment">+1</button>
                                                <button type="button" wire:click="restaurarRecursoTokenFicha({{ $campo->id }})" class="text-[.7rem] text-parchment/35 underline decoration-dotted hover:text-parchment/65">máximo</button>
                                            </div>
                                        @else
                                            <div class="flex items-center gap-2">
                                                <p class="flex-1 rounded border border-white/10 bg-white/[.02] px-3 py-2 text-[.85rem] text-parchment/70">
                                                    {{ $info['maximo'] ?? '--' }}
                                                </p>
                                                @if (filled($info['maximo']))
                                                    <button type="button" wire:click="rolarValorFichaToken({{ $campo->id }})"
                                                        wire:loading.attr="disabled"
                                                        class="shrink-0 rounded border border-accent/50 px-3 py-2 font-heading text-[.65rem] uppercase tracking-wider text-accent/80 transition-colors hover:bg-accent/10">
                                                        Rolar
                                                    </button>
                                                @endif
                                            </div>
                                            @if ($campo->dado_combinado_id)
                                                @php $campoCombinado = $dadosFichaToken['modulosFicha']->flatMap(fn ($m) => $m->campos)->firstWhere('id', $campo->dado_combinado_id); @endphp
                                                @if ($campoCombinado)
                                                    <span class="mt-0.5 block text-[.68rem] text-parchment/30">+ {{ $campoCombinado->nome }} ao rolar</span>
                                                @endif
                                            @endif
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- módulos papel=catalogo (habilidades, itens, magias,
                             classes, antecedentes...) -- só leitura, mostra os
                             itens que o personagem já tem escolhidos na ficha
                             de verdade. Nenhum módulo aqui (sem item escolhido
                             nenhum) simplesmente não aparece, pra não poluir
                             este painel de referência rápida. --}}
                        @foreach ($dadosFichaToken['modulosCatalogo'] as $moduloCatalogo)
                            @php $escolhidos = $dadosFichaToken['conteudosEscolhidosPorModulo'][$moduloCatalogo->id] ?? collect(); @endphp
                            @continue($escolhidos->isEmpty())
                            <div class="mt-2 border-t border-white/10 pt-3" wire:key="mesa-modulo-catalogo-{{ $moduloCatalogo->id }}">
                                <span class="mb-2 block font-heading text-[.7rem] uppercase tracking-[.15em] text-accent/50">{{ $moduloCatalogo->nome }}</span>

                                <div class="flex flex-col gap-1.5">
                                    @foreach ($escolhidos as $conteudo)
                                        <div wire:key="mesa-escolhido-{{ $conteudo->id }}" x-data="{ expandido: false }" class="rounded border border-white/10 bg-white/[.03] px-3 py-1.5">
                                            <button type="button" @click="expandido = !expandido" class="flex w-full items-center gap-2 text-left">
                                                <svg class="h-3 w-3 flex-shrink-0 text-parchment/35 transition-transform" :class="{ 'rotate-90': expandido }" viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 1l4 4-4 4"/></svg>
                                                <span class="flex-1 truncate text-[.85rem] text-parchment/85">{{ $conteudo->nome }}</span>
                                            </button>

                                            {{-- mesma partial "somente leitura" que a tela do Criador e
                                                 a ficha de verdade do jogador já usam pra "ver tudo". --}}
                                            <div x-show="expandido" x-cloak x-transition class="mt-2 border-t border-white/10 pt-2">
                                                @if ($conteudo->descricao)
                                                    <p class="mb-2 text-[.82rem] leading-relaxed text-parchment/55">{{ $conteudo->descricao }}</p>
                                                @endif
                                                @foreach ($moduloCatalogo->campos as $campo)
                                                    @include('criador.conteudos.campo-valor', ['campo' => $campo])
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>

                <div class="mt-6 flex items-center justify-between gap-2">
                    @if ($papel === 'mestre')
                        <button type="button" wire:click="removerToken({{ $tokenSelecionado->id }})" wire:confirm="Excluir esse token?"
                            class="rounded border border-ember/40 px-4 py-2 font-heading text-[.68rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                            Excluir
                        </button>
                    @else
                        <span></span>
                    @endif

                    <button type="button" wire:click="salvarToken"
                        class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-5 py-2 font-heading text-[.68rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                        Salvar
                    </button>
                </div>
        </div>
    @endif

    <div
        x-data="{
            chatAberto: (localStorage.getItem('mesa-chat-aberto') ?? '1') === '1',
            chatGrande: (localStorage.getItem('mesa-chat-grande') ?? '0') === '1',
        }"
        class="flex w-full flex-col rounded border border-accent/30 bg-[#14141c] p-4 lg:w-80"
    >
        <div class="flex items-center justify-between gap-2" :class="chatAberto ? 'mb-3' : ''">
            <button type="button"
                @click="chatAberto = !chatAberto; localStorage.setItem('mesa-chat-aberto', chatAberto ? '1' : '0')"
                class="flex-1 text-left font-heading text-[.8rem] uppercase tracking-wider text-parchment/70"
            >
                Chat &amp; Dados
            </button>

            <div class="flex items-center gap-1.5">
                <button type="button" x-show="chatAberto" x-cloak
                    @click="chatGrande = !chatGrande; localStorage.setItem('mesa-chat-grande', chatGrande ? '1' : '0')"
                    title="Aumentar ou diminuir a área do chat"
                    class="flex h-6 w-6 items-center justify-center rounded border border-white/10 text-parchment/50 transition-colors hover:border-white/20 hover:text-parchment/80"
                >
                    <svg x-show="!chatGrande" class="h-3 w-3" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.3">
                        <path d="M1 4V1h3M8 1h3v3M11 8v3H8M4 11H1V8"/>
                    </svg>
                    <svg x-show="chatGrande" x-cloak class="h-3 w-3" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.3">
                        <path d="M4 1v3H1M8 1v3h3M8 11V8h3M4 11V8H1"/>
                    </svg>
                </button>

                <button type="button"
                    @click="chatAberto = !chatAberto; localStorage.setItem('mesa-chat-aberto', chatAberto ? '1' : '0')"
                    class="flex h-6 w-6 items-center justify-center text-parchment/50 hover:text-parchment/80"
                >
                    <svg class="h-3.5 w-3.5 shrink-0 transition-transform" :class="chatAberto ? '' : '-rotate-90'"
                        viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5">
                        <path d="M2 4l4 4 4-4"/>
                    </svg>
                </button>
            </div>
        </div>

        <div x-show="chatAberto" x-cloak>
            <div
                wire:key="chat-lista-{{ $mensagens->count() }}"
                x-init="$nextTick(() => { $el.scrollTop = $el.scrollHeight })"
                class="mb-3 flex flex-col gap-2 overflow-y-auto rounded border border-white/10 bg-black/25 p-2.5"
                :class="chatGrande ? 'h-[34rem]' : 'h-72'"
            >
                @forelse ($mensagens as $msg)
                    <div class="text-[.82rem] leading-snug" wire:key="msg-{{ $msg->id }}">
                        <span class="font-heading text-[.68rem] uppercase tracking-wider {{ $msg->autor_tipo === 'mestre' ? 'text-ember' : 'text-accent' }}">
                            {{ $msg->autor_nome }}
                        </span>
                        @if ($msg->ehRolagem())
                            <span class="italic {{ $msg->oculta ? 'text-ember/70' : 'text-parchment/70' }}">rolou 🎲 {{ $msg->texto }}</span>
                            @if ($msg->oculta)
                                <span title="Visível só pra você" class="ml-1 rounded-full border border-ember/30 px-1.5 py-0.5 font-heading text-[.55rem] uppercase tracking-wider text-ember/70">🔒 oculto</span>
                            @endif
                        @else
                            <span class="text-parchment/80">: {{ $msg->texto }}</span>
                        @endif
                    </div>
                @empty
                    <p class="text-[.8rem] italic text-parchment/30">Nenhuma mensagem ainda -- diga oi ou role um dado.</p>
                @endforelse
            </div>

            <form wire:submit.prevent="enviarMensagem" class="mb-2 flex gap-2">
                <input type="text" wire:model="novaMensagem" maxlength="1000" placeholder="Mensagem..."
                    class="min-w-0 flex-1 rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                <button type="submit"
                    class="shrink-0 rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-[rgb(var(--accent-fg))] transition-all hover:brightness-110">
                    Enviar
                </button>
            </form>

            <form wire:submit.prevent="rolarDados" class="flex gap-2">
                <input type="text" wire:model="novaRolagem" placeholder="ex: 1d20+5"
                    class="min-w-0 flex-1 rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">
                <button type="submit"
                    class="shrink-0 rounded border border-ember/40 px-3 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                    🎲 Rolar
                </button>
            </form>
            @error('novaRolagem')
                <p class="mt-1 text-[.72rem] text-ember">{{ $message }}</p>
            @enderror

            @if ($papel === 'mestre')
                <label class="mt-2 flex w-fit cursor-pointer items-center gap-2" title="Enquanto ligado, suas rolagens ficam visíveis só pra você">
                    <span class="relative">
                        <input type="checkbox" wire:model="rolagemOculta" class="peer sr-only">
                        <span class="block h-4 w-8 rounded-full bg-white/10 transition-colors peer-checked:bg-ember/60"></span>
                        <span class="absolute left-0.5 top-0.5 h-3 w-3 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-4 peer-checked:bg-[rgb(var(--accent-fg))]"></span>
                    </span>
                    <span class="text-[.72rem] uppercase tracking-wider text-parchment/45">🔒 Rolar oculto</span>
                </label>
            @endif
        </div>
    </div>

    </div>
    </div>
    </div>
    </div>
</div>
