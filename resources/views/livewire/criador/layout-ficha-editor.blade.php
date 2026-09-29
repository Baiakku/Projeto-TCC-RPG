<div>
    @if ($modulosFicha->isEmpty() && $modulosCatalogo->isEmpty())
        <p class="rounded border border-dashed border-parchment/10 p-8 text-center italic text-parchment/30">
            Este sistema ainda não tem nenhum módulo. Crie um em
            <a href="{{ route('criador.sistemas.modulos.index', $sistema) }}" class="text-accent underline">Módulos</a> primeiro.
        </p>
    @endif

    {{-- ── TODO módulo visível (ficha E catálogo) ganha posição/tamanho
         LIVRES, um grid dentro do outro (este aqui arranja os MÓDULOS
         entre si; o de dentro de um módulo papel=ficha, já existente,
         arranja os CAMPOS daquele módulo -- catálogo não tem um "dentro"
         pra arranjar, só a prévia). Pedido do usuário (2026-09-28): poder
         colocar, ex, "Perícias" do lado de "Atributos" e mais estreita/
         alta -- depois pediu pra valer pros OUTROS módulos também
         (catálogo). wire:key muda (hash de id:x:y:w:h:nome de TODOS os
         módulos) toda vez que algum muda de posição/tamanho -- Livewire
         troca o grid inteiro, GridStack reinicia do zero a partir do HTML
         mais novo (mesmo raciocínio do grid de campos, ver
         _ficha-layout-editor.blade.php). --}}
    @php
        $todosModulos = $modulosFicha->concat($modulosCatalogo);
        $chaveModulos = md5($todosModulos->map(
            fn ($m) => "{$m->id}:{$m->layout_x}:{$m->layout_y}:{$m->layout_largura}:{$m->layout_altura}:{$m->nome}"
        )->implode('|'));
    @endphp
    @if ($todosModulos->isNotEmpty())
        <div wire:key="modulos-{{ $chaveModulos }}" wire:ignore x-data="window.layoutModulosEditor()" class="mb-8">
            <style>
                /* overflow-y:auto de propósito (é o próprio default do
                   GridStack pra ".grid-stack-item-content" -- diferente do
                   grid de CAMPO, aqui não vale esconder o conteúdo: se o
                   Criador deixar um módulo baixo demais pro que tem dentro
                   (ex: "Perícias" estreita com muitos campos), melhor
                   aparecer uma barra de rolagem DENTRO da caixa do módulo
                   -- avisa que precisa de mais altura -- do que cortar
                   campos de verdade sem nenhum aviso). */
                .layout-modulos-grid > .grid-stack-item > .grid-stack-item-content {
                    background: rgba(0, 0, 0, .2);
                    border: 1px solid rgb(var(--accent) / .15);
                    border-radius: .375rem;
                    padding: 1rem;
                    overflow-x: hidden;
                    overflow-y: auto;
                }
                .modulo-drag-handle {
                    cursor: grab;
                }
                .modulo-drag-handle:active {
                    cursor: grabbing;
                }
                /* puxador de redimensionar do MÓDULO -- um pouco maior que o
                   do campo (.ui-resizable-se em _ficha-layout-editor.blade.php)
                   pra não confundir os dois níveis visualmente. */
                .layout-modulos-grid > .grid-stack-item > .ui-resizable-se {
                    width: 20px !important;
                    height: 20px !important;
                    right: 4px !important;
                    bottom: 4px !important;
                    background-color: rgb(var(--accent) / .18);
                    background-image: none !important;
                    border: 1px solid rgb(var(--accent) / .55);
                    border-radius: 4px;
                }
                .layout-modulos-grid > .grid-stack-item > .ui-resizable-se::after {
                    content: '';
                    position: absolute;
                    right: 4px;
                    bottom: 4px;
                    width: 8px;
                    height: 8px;
                    border-right: 2px solid rgb(var(--accent) / .9);
                    border-bottom: 2px solid rgb(var(--accent) / .9);
                }
            </style>
            <div class="grid-stack layout-modulos-grid">
                @foreach ($modulosFicha as $modulo)
                    <div class="grid-stack-item"
                        gs-id="{{ $modulo->id }}"
                        gs-x="{{ $modulo->layout_x }}"
                        gs-y="{{ $modulo->layout_y }}"
                        gs-w="{{ $modulo->layout_largura }}"
                        gs-h="{{ $modulo->layout_altura }}">
                        <div class="grid-stack-item-content">
                            <div class="modulo-drag-handle mb-3 flex flex-wrap items-center gap-2 font-heading text-[.75rem] uppercase tracking-[.15em] text-accent/60">
                                <svg class="h-3 w-3 flex-shrink-0 text-parchment/25" viewBox="0 0 10 16" fill="currentColor">
                                    <circle cx="2" cy="2" r="1.3"/><circle cx="8" cy="2" r="1.3"/>
                                    <circle cx="2" cy="8" r="1.3"/><circle cx="8" cy="8" r="1.3"/>
                                    <circle cx="2" cy="14" r="1.3"/><circle cx="8" cy="14" r="1.3"/>
                                </svg>
                                {{ $modulo->nome }}
                                <span class="rounded-full border border-white/10 px-2 py-0.5 text-[.6rem] normal-case tracking-normal text-parchment/35">
                                    atributos da ficha
                                </span>
                                <span class="h-px flex-1 bg-gradient-to-r from-accent/15 to-transparent"></span>
                                <span class="normal-case tracking-normal text-[.72rem] italic text-parchment/25">arraste pra mover, puxe o canto pra redimensionar</span>
                            </div>

                            @include('livewire.criador._ficha-layout-editor', ['modulo' => $modulo, 'campos' => $modulo->campos])
                        </div>
                    </div>
                @endforeach

                @foreach ($modulosCatalogo as $modulo)
                    <div class="grid-stack-item"
                        gs-id="{{ $modulo->id }}"
                        gs-x="{{ $modulo->layout_x }}"
                        gs-y="{{ $modulo->layout_y }}"
                        gs-w="{{ $modulo->layout_largura }}"
                        gs-h="{{ $modulo->layout_altura }}">
                        <div class="grid-stack-item-content">
                            <div class="modulo-drag-handle mb-3 flex flex-wrap items-center gap-2 font-heading text-[.75rem] uppercase tracking-[.15em] text-accent/60">
                                <svg class="h-3 w-3 flex-shrink-0 text-parchment/25" viewBox="0 0 10 16" fill="currentColor">
                                    <circle cx="2" cy="2" r="1.3"/><circle cx="8" cy="2" r="1.3"/>
                                    <circle cx="2" cy="8" r="1.3"/><circle cx="8" cy="8" r="1.3"/>
                                    <circle cx="2" cy="14" r="1.3"/><circle cx="8" cy="14" r="1.3"/>
                                </svg>
                                {{ $modulo->nome }}
                                <span class="rounded-full border border-white/10 px-2 py-0.5 text-[.6rem] normal-case tracking-normal text-parchment/35">
                                    catálogo
                                </span>
                                <span class="h-px flex-1 bg-gradient-to-r from-accent/15 to-transparent"></span>
                                <span class="normal-case tracking-normal text-[.72rem] italic text-parchment/25">arraste pra mover, puxe o canto pra redimensionar</span>
                            </div>

                            {{-- prévia de mentirinha (não funcional, não
                                 existe Ficha nenhuma sendo editada) pra
                                 mostrar onde essa seção cai -- o que dá pra
                                 mexer aqui é POSIÇÃO/TAMANHO (arrastar
                                 acima), não o conteúdo do catálogo em si. --}}
                            <div class="rounded border border-dashed border-white/10 bg-white/[.02] p-4">
                                <p class="mb-3 text-[.78rem] text-parchment/40">
                                    {{ $modulo->conteudos_count }} {{ Str::plural('item', $modulo->conteudos_count) }} público{{ $modulo->conteudos_count != 1 ? 's' : '' }} nesse catálogo --
                                    na ficha, o jogador escolhe {{ $modulo->selecao_unica ? 'só 1 item' : 'um ou mais itens' }} daqui.
                                </p>
                                <div class="flex flex-wrap items-center gap-2 opacity-50">
                                    <div class="min-w-[180px] flex-1 rounded border border-accent/25 bg-white/[.04] px-3 py-1.5 text-[.85rem] text-parchment/40">Selecione...</div>
                                    <div class="shrink-0 rounded border border-accent/50 bg-accent/10 px-4 py-1.5 font-heading text-[.65rem] uppercase tracking-wider text-accent">Adicionar</div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($totalOcultos > 0)
        <p class="text-center text-[.78rem] italic text-parchment/30">
            {{ $totalOcultos }} {{ Str::plural('módulo', $totalOcultos) }} inativo{{ $totalOcultos != 1 ? 's' : '' }} ou só pro mestre não {{ $totalOcultos != 1 ? 'aparecem' : 'aparece' }} aqui -- o jogador também não veria. Gerencie em
            <a href="{{ route('criador.sistemas.modulos.index', $sistema) }}" class="text-accent underline">Módulos</a>.
        </p>
    @endif
</div>
