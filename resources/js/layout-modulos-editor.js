import { GridStack } from 'gridstack';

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

            this.grid.on('change', () => {
                const posicoes = this.grid.save(false).map((item) => ({
                    id: parseInt(item.id, 10),
                    x: item.x ?? 0,
                    y: item.y ?? 0,
                    w: item.w ?? 1,
                    h: item.h ?? 1,
                }));

                this.$wire.call('salvarLayoutModulos', posicoes);
            });

            if (typeof this.$cleanup === 'function') {
                this.$cleanup(() => this.grid?.destroy(false));
            }
        },
    };
}
