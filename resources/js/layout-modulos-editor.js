import { GridStack } from 'gridstack';
import { posicoesDoGrid } from './ficha-layout-editor';

// Igual resources/js/ficha-layout-editor.js, um nível acima: aqui é o grid
// dos MÓDULOS entre si (ex: "Perícias" do lado de "Atributos"), não dos
// campos de dentro de um módulo. `handle: '.modulo-drag-handle'` restringe
// o arraste ao cabeçalho de cada módulo -- sem isso, o mousedown pra
// arrastar um CAMPO (grid interno, já existente) dentro da área do módulo
// seria capturado por ESTE grid externo também (os dois ocupam a mesma
// região da tela), competindo pelo mesmo gesto. GridStack suporta grid
// dentro de grid nativamente (".grid-stack" aninhado dentro de um
// ".grid-stack-item-content") -- cada instância só enxerga os
// ".grid-stack-item" que são filhos DIRETOS do seu próprio container.
export function layoutModulosEditor() {
    return {
        grid: null,

        init() {
            this.grid = GridStack.init({
                column: 12,
                cellHeight: 70,
                margin: 8,
                float: true,
                animate: true,
                oneColumnSize: 640,
                alwaysShowResizeHandle: true,
                handle: '.modulo-drag-handle',
            // seletor específico (não só ".grid-stack") de propósito: dentro
            // de cada módulo tem OUTRO ".grid-stack" aninhado (o grid de
            // campos daquele módulo, já existente) -- um querySelector
            // genérico até acertaria por ordem de documento hoje, mas fica
            // frágil a qualquer mudança de marcação futura.
            }, this.$el.querySelector('.grid-stack.layout-modulos-grid'));

            // GridStack (v10+) dispara o "change" de um grid ANINHADO no
            // grid mais EXTERNO (ver _triggerEvent() no gridstack.js), não
            // no próprio grid de campos -- então o listener do
            // ficha-layout-editor.js nunca rodava aqui dentro, e este aqui
            // rodava salvando só a posição dos MÓDULOS. Bug real: arrastar
            // ou redimensionar um campo no Layout da Ficha não salvava
            // nada. Por isso despacha por `node.grid`: o grid de quem
            // mudou decide se salva módulos ou campos.
            this.grid.on('change', (_event, nodes) => {
                // compara pelo ELEMENTO, não pela instância: `this.grid` é
                // um Proxy reativo do Alpine, nunca === ao `n.grid` cru.
                const externo = this.grid.el;
                const grids = new Map();
                (nodes || []).forEach((n) => n.grid && grids.set(n.grid.el, n.grid));
                if (grids.size === 0) {
                    grids.set(externo, this.grid);
                }

                grids.forEach((grid, el) => {
                    this.$wire.call(
                        el === externo ? 'salvarLayoutModulos' : 'salvarLayout',
                        posicoesDoGrid(grid),
                    );
                });
            });

            if (typeof this.$cleanup === 'function') {
                this.$cleanup(() => this.grid?.destroy(false));
            }
        },
    };
}
