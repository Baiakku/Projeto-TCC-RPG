{{--
    Grid arrastável/redimensionável de UM módulo -- GridStack.js (ver
    resources/js/ficha-layout-editor.js) deixa o Criador reposicionar cada
    campo livremente num grid de 12 colunas. Incluído uma vez por módulo
    papel=ficha em resources/views/livewire/criador/layout-ficha-editor.blade.php
    (tela dedicada "Layout da Ficha" -- ver App\Livewire\Criador\
    LayoutFichaEditor). Recebe $modulo e $campos.

    Cada caixa mostra um placeholder por tipo (não é funcional -- não existe
    uma Ficha de verdade aqui, é o Criador desenhando os módulos). Renomear/
    mudar tipo/fórmula/etc. continua em "Editar Módulo" -- este editor só
    controla POSIÇÃO e TAMANHO.

    wire:key muda (hash de id:x:y:w:h:nome:tipo de todo mundo) toda vez que
    qualquer coisa relevante muda -- Livewire então SUBSTITUI o nó inteiro
    em vez de só atualizar atributos, o que reinicializa o GridStack do zero
    a partir do HTML mais novo do servidor (ver o x-data no JS). Mais
    simples e mais robusto do que sincronizar add/remove/resize via eventos
    JS separados.

    wire:ignore.self é OBRIGATÓRIO aqui, mesmo com o wire:key acima -- bug
    real relatado pelo usuário: como a tela "Layout da Ficha" tem um grid
    POR módulo na mesma página, mexer no grid de UM módulo (ex: arrastar um
    campo de "Combate") dispara `salvarLayout()`, que re-renderiza o
    componente INTEIRO (todos os módulos de uma vez). Pro módulo que
    mudou, o wire:key diferente faz o Livewire trocar o nó inteiro (ok).
    Mas pros módulos que NÃO mudaram, o wire:key bate igual -- sem
    wire:ignore, o Livewire ainda assim ENTRA na subárvore pra comparar
    atributo por atributo contra o HTML puro recém-renderizado, e como o
    GridStack tinha adicionado estilo inline (transform/posição) que o
    Blade puro não tem, o Livewire apaga esse estilo -- todos os campos
    daquele módulo colapsam uns em cima dos outros visualmente (o dado no
    banco nunca mudou, só a posição NA TELA fica errada até recarregar a
    página). wire:ignore.self impede o Livewire de sequer olhar pra dentro
    deste elemento depois do primeiro render, então só o módulo que o
    Criador está mexendo de fato é afetado.
--}}
@php
    $chaveLayout = md5($campos->map(
        fn ($c) => "{$c->id}:{$c->posicao_x}:{$c->posicao_y}:{$c->largura}:{$c->altura}:{$c->nome}:{$c->tipo}"
    )->implode('|'));
@endphp

@if ($campos->isEmpty())
    <p class="text-[.8rem] italic text-parchment/25">Nenhum campo definido nesse módulo ainda.</p>
@else
    {{-- sem x-init="init()" aqui de propósito: Alpine já chama sozinho
         qualquer método chamado "init" que exista no objeto de x-data --
         declarar os dois juntos chama init() DUAS vezes (bug real:
         GridStack inicializado duplicado no mesmo elemento, arrasto
         quebrado). --}}
    <div wire:key="layout-editor-{{ $modulo->id }}-{{ $chaveLayout }}" wire:ignore x-data="window.fichaLayoutEditor()">
        <style>
            .ficha-layout-grid .grid-stack-item-content {
                background: rgba(255, 255, 255, .03);
                border: 1px dashed rgb(var(--accent) / .35);
                border-radius: .375rem;
                padding: .375rem .625rem;
                cursor: grab;
                /* !important necessário: o CSS do próprio GridStack define
                   ".grid-stack>.grid-stack-item>.grid-stack-item-content"
                   com overflow-y:auto e 3 classes de especificidade -- mais
                   específico que a regra daqui (2 classes) -- então sem
                   !important essa barrinha de scroll ganhava e aparecia
                   sozinha dentro de CADA campo sempre que o mockup (rótulo +
                   placeholder) passava 1px da altura da caixa (bug real:
                   em TODOS os campos de altura 1 linha, não só nos maiores). */
                overflow: hidden !important;
            }
            .ficha-layout-grid .grid-stack-placeholder-content {
                background: rgb(var(--accent) / .12) !important;
                border: 1px dashed rgb(var(--accent) / .6) !important;
                border-radius: .375rem;
            }
            /* puxador de redimensionar -- alwaysShowResizeHandle deixa ele
               sempre visível (ver ficha-layout-editor.js); sem isso o
               ícone cinza padrão do GridStack destoa do tema escuro e
               fica pequeno/apagado demais pra perceber que dá pra
               arrastar dali. */
            .ficha-layout-grid .ui-resizable-se {
                width: 16px !important;
                height: 16px !important;
                right: 2px !important;
                bottom: 2px !important;
                background-color: rgb(var(--accent) / .18);
                background-image: none !important;
                border: 1px solid rgb(var(--accent) / .55);
                border-radius: 3px;
            }
            .ficha-layout-grid .ui-resizable-se::after {
                content: '';
                position: absolute;
                right: 3px;
                bottom: 3px;
                width: 6px;
                height: 6px;
                border-right: 2px solid rgb(var(--accent) / .9);
                border-bottom: 2px solid rgb(var(--accent) / .9);
            }
        </style>
        <div class="grid-stack ficha-layout-grid">
            @foreach ($campos as $campo)
                <div class="grid-stack-item"
                    gs-id="{{ $campo->id }}"
                    gs-x="{{ $campo->posicao_x }}"
                    gs-y="{{ $campo->posicao_y }}"
                    gs-w="{{ $campo->largura }}"
                    gs-h="{{ $campo->altura }}">
                    <div class="grid-stack-item-content">
                        <label class="mb-0.5 block truncate font-heading text-[.6rem] uppercase leading-tight tracking-wider text-parchment/50">
                            {{ $campo->nome }}
                        </label>
                        @if ($campo->tipo === 'booleano')
                            <span class="block h-5 w-9 rounded-full bg-white/10"></span>
                        @elseif ($campo->tipo === 'lista' || $campo->tipo === 'referencia')
                            <div class="w-full truncate rounded border border-white/10 bg-white/[.03] px-2.5 py-1 text-[.75rem] leading-tight text-parchment/25">Selecione...</div>
                        @elseif ($campo->tipo === 'dado')
                            <div class="w-full truncate rounded border border-white/10 bg-white/[.03] px-2.5 py-1 text-[.75rem] leading-tight text-parchment/25">1d6</div>
                        @elseif ($campo->tipo === 'numero')
                            <div class="w-full truncate rounded border border-white/10 bg-white/[.03] px-2.5 py-1 text-[.75rem] leading-tight text-parchment/25">0</div>
                        @else {{-- texto --}}
                            <div class="w-full truncate rounded border border-white/10 bg-white/[.03] px-2.5 py-1 text-[.75rem] leading-tight text-parchment/25">texto</div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
